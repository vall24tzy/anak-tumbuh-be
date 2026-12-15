<?php

namespace Tests\Feature\Student;

use App\Models\AuditLog;
use App\Models\QrToken;
use App\Models\Rombel;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassAssignment;
use App\Models\User;
use App\Services\Student\QrTokenService;
use App\Services\Student\RandomSecretHasher;
use App\Services\User\AuditLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mockery;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use RuntimeException;
use Tests\Concerns\CreatesSchoolFixtures;
use Tests\TestCase;

// FEAT-QR-001 (DF-03 s/d DF-07; Matrix v5.4 DRAF #70, #62, #63; addendum FEAT-QR-Cards-School bagian 1 dan 3).
// POST /api/v1/rombels/{rombel_id}/qr-cards: Teacher own active rombel menerbitkan token QR untuk siswa AKTIF yang
// BELUM PERNAH punya QR (qr_tokens.regenerated_at NULL, termasuk yang belum punya baris), lalu menerima data kartu.
//
// Yang dikunci: role/scope (401/403/404/403), kelayakan siswa, atomik (satu transaksi), audit satu baris per siswa
// SETELAH commit, login QR end-to-end, tidak idempoten (panggilan kedua kosong), no-store, qr_payload tidak masuk log,
// limiter `qr-cards` (5/menit per akun, bukan bucket anon, 401/403 tidak memakai kuota), parameter diabaikan, routing.
// QrTokenTest yang sudah ada tetap hijau (kontrak regenerate() tidak berubah).

class QrCardsTest extends TestCase
{
    use RefreshDatabase, CreatesSchoolFixtures;

    /**
     * Satu sekolah, satu Academic Year aktif, rombel VII-A, satu Teacher (assignment aktif) dan N siswa aktif
     * yang masing-masing punya assignment aktif dan baris qr_tokens placeholder (regenerated_at NULL),
     * persis seperti hasil POST /students.
     *
     * @return array{school: School, rombel: Rombel, teacher: User, students: Student[]}
     */
    protected function kelas(array $names = ['Citra', 'Budi', 'Ani'], string $nip = '1001', string $schoolName = 'SDN 1 Contoh'): array
    {
        $school = School::create(['name' => $schoolName, 'kecamatan' => 'Cileunyi', 'kabupaten' => 'Kabupaten Bandung']);
        $year = $this->fxAcademicYear($school);
        $rombel = $this->fxRombel($school, $year, 'VII-A');
        $teacher = $this->fxTeacher($school, $nip);
        $this->fxTeacherAssignment($teacher->teacher, $rombel);

        $students = [];
        foreach ($names as $i => $name) {
            $students[] = $this->tambahSiswa($school, $rombel, $name, $nip . sprintf('%04d', $i));
        }

        return compact('school', 'rombel', 'teacher', 'students');
    }

    protected function tambahSiswa(School $school, Rombel $rombel, string $fullname, string $nisn, bool $denganBarisQr = true): Student
    {
        $student = $this->fxStudent($school, $nisn)->student;
        $student->update(['fullname' => $fullname]);
        $this->fxStudentAssignment($student, $rombel);

        if ($denganBarisQr) {
            QrToken::create(['student_id' => $student->id, 'token_hash' => Hash::make((string) Str::uuid())]);
        }

        return $student->fresh();
    }

    protected function cards(User $user, int $rombelId, array $query = [], array $body = [])
    {
        // Guard `api` menyimpan user antar-request di test yang sama; reset supaya setiap permintaan benar-benar
        // diautentikasi dari token-nya sendiri (penting untuk kunci limiter per akun).
        auth()->forgetGuards();
        $token = $this->fxToken($user);
        auth()->forgetGuards();

        $uri = "/api/v1/rombels/{$rombelId}/qr-cards" . ($query ? '?' . http_build_query($query) : '');

        return $this->postJson($uri, $body, ['Authorization' => "Bearer {$token}"]);
    }

    protected function loginQr(string $payload)
    {
        auth()->forgetGuards();

        return $this->postJson('/api/v1/auth/login/student/qr', ['qr_payload' => $payload]);
    }

    // ---------- bentuk respons ----------

    /** @test */
    public function teacher_own_active_rombel_200_dengan_struktur_urutan_dan_meta(): void
    {
        $k = $this->kelas(['Citra', 'Budi', 'Ani']);

        $response = $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200);

        $this->assertSame(['id' => $k['rombel']->id, 'name' => 'VII-A', 'grade_level' => 7], $response->json('data.rombel'));
        $this->assertSame(
            ['id' => $k['school']->id, 'name' => 'SDN 1 Contoh', 'kecamatan' => 'Cileunyi', 'kabupaten' => 'Kabupaten Bandung'],
            $response->json('data.school')
        );

        $cards = $response->json('data.cards');
        $this->assertSame(['Ani', 'Budi', 'Citra'], array_column($cards, 'fullname'), 'urut fullname ASC');

        foreach ($cards as $card) {
            $this->assertSame(['student_id', 'fullname', 'qr_payload'], array_keys($card));
            $this->assertStringContainsString('.', $card['qr_payload']);
            $decoded = json_decode(base64_decode(explode('.', $card['qr_payload'])[0]), true);
            $this->assertSame($card['student_id'], $decoded['student_id']);
        }

        $this->assertSame(['total' => 3, 'skipped_already_issued' => 0], $response->json('meta'));
        $this->assertSame(['data', 'meta'], array_keys($response->json()));

        foreach ($k['students'] as $student) {
            $this->assertNotNull(QrToken::where('student_id', $student->id)->first()->regenerated_at);
        }
    }

    /** @test */
    public function data_rombel_memuat_grade_level_integer_sama_dengan_kolom_rombels_feat_qr_002(): void
    {
        $k = $this->kelas(['Citra', 'Budi', 'Ani']);
        $k['rombel']->update(['grade_level' => 5]); // beda dari bawaan fixture (7) supaya asersi membedakan

        $response = $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200);

        $this->assertSame(['id', 'name', 'grade_level'], array_keys($response->json('data.rombel')));
        $this->assertSame(5, $response->json('data.rombel.grade_level'), 'integer, bukan string');
        $this->assertSame(['rombel', 'school', 'cards'], array_keys($response->json('data')));
        $this->assertSame(['id', 'name', 'kecamatan', 'kabupaten'], array_keys($response->json('data.school')));
        $this->assertSame(['total' => 3, 'skipped_already_issued' => 0], $response->json('meta'));
    }

    /** @test */
    public function grade_level_tidak_menambah_query_rombels_dan_tidak_per_baris_feat_qr_002(): void
    {
        $hitungQueryRombels = function (array $k): int {
            auth()->forgetGuards();
            $token = $this->fxToken($k['teacher']);
            auth()->forgetGuards();

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->postJson("/api/v1/rombels/{$k['rombel']->id}/qr-cards", [], ['Authorization' => "Bearer {$token}"])->assertStatus(200);
            $log = DB::getQueryLog();
            DB::disableQueryLog();

            return count(array_filter($log, function ($q) {
                $sql = strtolower($q['query']);

                return str_contains($sql, 'from "rombels"') || str_contains($sql, 'join "rombels"');
            }));
        };

        $kecil = $this->kelas(['Ani', 'Budi'], '1001', 'SDN Kecil');
        $besar = $this->kelas(['Ani', 'Budi', 'Citra', 'Dedi', 'Eka'], '2001', 'SDN Besar');
        $besar['rombel']->update(['grade_level' => 9]);

        $a = $hitungQueryRombels($kecil);
        $b = $hitungQueryRombels($besar);

        $this->assertSame(1, $a, 'hanya satu query ke rombels (pencarian rombel); grade_level dari model yang sama');
        $this->assertSame($a, $b, 'jumlah query rombels tidak bergantung pada jumlah siswa atau grade_level');
    }

    /** @test */
    public function nama_sama_diurutkan_dengan_id_naik(): void
    {
        $k = $this->kelas(['Sama', 'Sama']);

        $ids = array_column($this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200)->json('data.cards'), 'student_id');

        $this->assertSame([$k['students'][0]->id, $k['students'][1]->id], $ids);
    }

    /** @test */
    public function kecamatan_dan_kabupaten_null_bila_sekolah_belum_mengisinya(): void
    {
        $k = $this->kelas(['Ani']);
        $k['school']->update(['kecamatan' => null, 'kabupaten' => null]);

        $response = $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200);

        $this->assertNull($response->json('data.school.kecamatan'));
        $this->assertNull($response->json('data.school.kabupaten'));
        $this->assertArrayHasKey('kecamatan', $response->json('data.school'));
        $this->assertArrayHasKey('kabupaten', $response->json('data.school'));
    }

    /** @test */
    public function tidak_ada_siswa_yang_memenuhi_syarat_200_cards_kosong(): void
    {
        $k = $this->kelas([]);

        $response = $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200);

        $this->assertSame([], $response->json('data.cards'));
        $this->assertSame(['total' => 0, 'skipped_already_issued' => 0], $response->json('meta'));
        $this->assertSame(0, AuditLog::count());
    }

    // ---------- role dan scope ----------

    /** @test */
    public function role_selain_teacher_403_tanpa_token_401_dan_tidak_ada_token_berubah(): void
    {
        $k = $this->kelas(['Ani', 'Budi']);
        $hm = $this->fxHeadmaster($k['school'], '2001');
        // FEAT-ADMIN-001 (DS-03): Super Admin kini BOLEH; dikeluarkan dari daftar larangan ini dan diuji di
        // SuperAdminQrTest. Asersi Headmaster dan Student tidak berubah.
        $studentUser = $k['students'][0]->user;

        foreach ([$hm, $studentUser] as $user) {
            $this->cards($user, $k['rombel']->id)
                ->assertStatus(403)
                ->assertJsonPath('error.code', 'forbidden');
        }

        auth()->forgetGuards();
        $this->postJson("/api/v1/rombels/{$k['rombel']->id}/qr-cards")->assertStatus(401);

        $this->assertSame(0, QrToken::whereNotNull('regenerated_at')->count());
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function rombel_sekolah_lain_atau_tidak_ada_404_identik_dan_tidak_ada_yang_berubah(): void
    {
        $k = $this->kelas(['Ani']);
        $lain = $this->kelas(['Zeta'], '3001', 'SDN 2 Lain');

        $sekolahLain = $this->cards($k['teacher'], $lain['rombel']->id)->assertStatus(404);
        $tidakAda = $this->cards($k['teacher'], 999999)->assertStatus(404);

        $this->assertSame('not_found', $sekolahLain->json('error.code'));
        $this->assertSame($sekolahLain->json(), $tidakAda->json(), 'respons harus identik (anti-enumerasi)');

        $this->assertSame(0, QrToken::whereNotNull('regenerated_at')->count());
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function rombel_sekolah_sendiri_bukan_rombel_aktif_teacher_403(): void
    {
        $k = $this->kelas(['Ani']);
        $year = $k['rombel']->academicYear;
        $rombelB = $this->fxRombel($k['school'], $year, 'VII-B');
        $this->tambahSiswa($k['school'], $rombelB, 'Siswa B', '9990001');

        $this->cards($k['teacher'], $rombelB->id)
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'forbidden');

        $this->assertSame(0, QrToken::whereNotNull('regenerated_at')->count());
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function teacher_tanpa_assignment_aktif_403_pada_rombel_sekolahnya(): void
    {
        $k = $this->kelas(['Ani']);
        \App\Models\TeacherClassAssignment::where('teacher_id', $k['teacher']->teacher->id)->update(['is_active' => false]);

        $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(403);
        $this->assertSame(0, QrToken::whereNotNull('regenerated_at')->count());
    }

    /** @test */
    public function profil_teacher_inactive_403_pada_rombel_mana_pun_termasuk_rombel_sekolahnya_sendiri(): void
    {
        $k = $this->kelas(['Ani']);
        $rombelB = $this->fxRombel($k['school'], $k['rombel']->academicYear, 'VII-B');
        $k['teacher']->teacher->update(['status' => 'inactive']);

        foreach ([$k['rombel']->id, $rombelB->id, 999999] as $rombelId) {
            $this->cards($k['teacher'], $rombelId)->assertStatus(403);
        }

        $this->assertSame(0, QrToken::whereNotNull('regenerated_at')->count());
        $this->assertSame(0, AuditLog::count());
    }

    // ---------- kelayakan siswa ----------

    /** @test */
    public function hanya_siswa_aktif_yang_belum_pernah_punya_qr_diproses_sisanya_tidak_berubah(): void
    {
        $k = $this->kelas(['Ani', 'Budi'], '1001');
        [$ani, $budi] = $k['students'];

        // Budi sudah pernah punya QR (sudah dicetak): token_hash dan regenerated_at harus tetap persis sama.
        $sudah = QrToken::where('student_id', $budi->id)->first();
        $sudah->update(['regenerated_at' => '2026-11-01 08:00:00']);
        $hashSebelum = $sudah->fresh()->token_hash;

        // Dona: aktif, TANPA baris qr_tokens sama sekali -> tetap diproses dan baris dibuat.
        $dona = $this->tambahSiswa($k['school'], $k['rombel'], 'Dona', '1001777', false);

        // Eka: status inactive walau assignment masih aktif (data tidak konsisten) -> tidak diproses, tidak dihitung.
        $eka = $this->tambahSiswa($k['school'], $k['rombel'], 'Eka', '1001888');
        $eka->update(['status' => 'inactive']);

        // Fani: graduated dengan assignment ended -> tidak diproses, tidak dihitung.
        $fani = $this->tambahSiswa($k['school'], $k['rombel'], 'Fani', '1001999');
        $fani->update(['status' => 'graduated']);
        StudentClassAssignment::where('student_id', $fani->id)->update(['status' => 'ended']);

        // Gita: aktif tetapi di rombel lain -> tidak tersentuh.
        $rombelB = $this->fxRombel($k['school'], $k['rombel']->academicYear, 'VII-B');
        $gita = $this->tambahSiswa($k['school'], $rombelB, 'Gita', '1002000');

        $response = $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200);

        $this->assertSame([$ani->id, $dona->id], array_column($response->json('data.cards'), 'student_id'));
        $this->assertSame(['total' => 2, 'skipped_already_issued' => 1], $response->json('meta'));

        $budiSesudah = QrToken::where('student_id', $budi->id)->first();
        $this->assertSame($hashSebelum, $budiSesudah->token_hash);
        $this->assertSame('2026-11-01 08:00:00', $budiSesudah->regenerated_at->format('Y-m-d H:i:s'));

        $this->assertNotNull(QrToken::where('student_id', $dona->id)->first()?->regenerated_at, 'baris qr_tokens dibuat');

        foreach ([$eka, $fani, $gita] as $tidakDiproses) {
            $this->assertNull(QrToken::where('student_id', $tidakDiproses->id)->first()?->regenerated_at, $tidakDiproses->fullname);
        }
    }

    // ---------- atomik, audit, tidak idempoten ----------

    /** @test */
    public function atomik_kegagalan_pada_siswa_ke_n_menggulung_semua_token_dan_tidak_ada_audit(): void
    {
        $k = $this->kelas(['Ani', 'Budi', 'Citra']);
        $hashSebelum = QrToken::orderBy('student_id')->pluck('token_hash', 'student_id')->all();

        $real = app(QrTokenService::class);
        $panggilan = 0;
        $mock = Mockery::mock(QrTokenService::class)->makePartial();
        $mock->shouldReceive('issueToken')->andReturnUsing(function (Student $student) use ($real, &$panggilan) {
            if (++$panggilan === 2) {
                throw new RuntimeException('gagal dipaksa pada siswa ke-2');
            }

            return $real->issueToken($student);
        });
        $this->app->instance(QrTokenService::class, $mock);

        $this->cards($k['teacher'], $k['rombel']->id)
            ->assertStatus(500)
            ->assertJsonPath('error.code', 'internal_error');

        $this->assertSame(2, $panggilan, 'siswa pertama sempat diterbitkan sebelum gagal');
        $this->assertSame(0, QrToken::whereNotNull('regenerated_at')->count());
        $this->assertSame($hashSebelum, QrToken::orderBy('student_id')->pluck('token_hash', 'student_id')->all());
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function audit_qr_regenerate_satu_baris_per_siswa_yang_diterbitkan_dan_ditulis_setelah_commit(): void
    {
        $k = $this->kelas(['Ani', 'Budi', 'Citra']);
        QrToken::where('student_id', $k['students'][1]->id)->update(['regenerated_at' => '2026-11-01 08:00:00']);

        $baseline = DB::transactionLevel(); // pembungkus RefreshDatabase
        $level = [];
        $real = app(AuditLogService::class);
        $spy = Mockery::mock(AuditLogService::class)->makePartial();
        $spy->shouldReceive('record')->andReturnUsing(function (...$args) use ($real, &$level) {
            $level[] = DB::transactionLevel();

            return $real->record(...$args);
        });
        $this->app->instance(AuditLogService::class, $spy);

        $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200);

        $rows = AuditLog::where('action', 'qr_regenerate')->orderBy('target_user_id')->get();
        $this->assertCount(2, $rows, 'Budi (sudah pernah) tidak ikut diaudit');
        $this->assertEqualsCanonicalizing(
            [$k['students'][0]->user_id, $k['students'][2]->user_id],
            $rows->pluck('target_user_id')->all()
        );
        $this->assertSame([$k['teacher']->id], $rows->pluck('actor_user_id')->unique()->values()->all());
        $this->assertSame(2, AuditLog::count());

        $this->assertSame([$baseline, $baseline], $level, 'audit ditulis di luar transaksi (setelah commit)');
    }

    /** @test */
    public function panggilan_kedua_kosong_tidak_idempoten_dan_payload_pertama_tetap_valid(): void
    {
        $k = $this->kelas(['Ani', 'Budi', 'Citra']);

        $pertama = $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200);
        $kedua = $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200);

        $this->assertCount(3, $pertama->json('data.cards'));
        $this->assertSame([], $kedua->json('data.cards'));
        $this->assertSame(['total' => 0, 'skipped_already_issued' => 3], $kedua->json('meta'));

        // Panggilan kedua tidak menerbitkan ulang: payload dari panggilan pertama masih berlaku.
        foreach ($pertama->json('data.cards') as $card) {
            $this->loginQr($card['qr_payload'])->assertStatus(200);
        }

        $this->assertSame(3, AuditLog::where('action', 'qr_regenerate')->count(), 'panggilan kedua tidak menulis audit');
    }

    // ---------- login end-to-end ----------

    /** @test */
    public function setiap_qr_payload_lolos_login_qr_dan_token_lama_tidak_berlaku_lagi(): void
    {
        $k = $this->kelas(['Ani', 'Budi']);
        $ani = $k['students'][0];

        // Token lama Ani yang sah (belum pernah dicetak, regenerated_at NULL), dibuat tangan.
        $lama = 'token-lama-ani';
        QrToken::where('student_id', $ani->id)->update(['token_hash' => RandomSecretHasher::make($lama)]);
        $payload = base64_encode(json_encode(['student_id' => $ani->id, 'token' => $lama]));
        $payloadLama = $payload . '.' . hash_hmac('sha256', $payload, config('app.key'));
        $this->loginQr($payloadLama)->assertStatus(200);

        $response = $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200);

        foreach ($response->json('data.cards') as $card) {
            $login = $this->loginQr($card['qr_payload'])->assertStatus(200);
            $student = collect($k['students'])->firstWhere('id', $card['student_id']);
            $this->assertSame($student->user_id, $login->json('data.user.id'));
        }

        $this->loginQr($payloadLama)->assertStatus(401);
    }

    /** @test */
    public function regenerate_satuan_tetap_berfungsi_dan_membatalkan_kartu_sekelas(): void
    {
        $k = $this->kelas(['Ani']);
        $kartu = $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200)->json('data.cards.0');

        auth()->forgetGuards();
        $satuan = $this->postJson(
            "/api/v1/qr-tokens/{$kartu['student_id']}/regenerate",
            [],
            ['Authorization' => 'Bearer ' . $this->fxToken($k['teacher'])]
        )->assertStatus(200);

        $this->loginQr($kartu['qr_payload'])->assertStatus(401);
        $this->loginQr($satuan->json('data.qr_payload'))->assertStatus(200);
    }

    // ---------- header dan log ----------

    /** @test */
    public function respons_sukses_memuat_cache_control_no_store(): void
    {
        $k = $this->kelas(['Ani']);

        $response = $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200);

        // Symfony dapat menambah `private`, jadi nilai akhir bisa `no-store, private`: cukup memuat no-store.
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    /** @test */
    public function qr_payload_tidak_masuk_log_aplikasi(): void
    {
        $handler = new TestHandler();
        $logger = new Logger('qr-test', [$handler]);
        Log::swap(new \Illuminate\Log\Logger($logger, app('events')));
        $this->app->instance(\Psr\Log\LoggerInterface::class, $logger);

        $k = $this->kelas(['Ani', 'Budi']);
        $response = $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200);

        $logText = json_encode(array_map(fn ($r) => [$r->message, $r->context, $r->extra], $handler->getRecords()));

        foreach ($response->json('data.cards') as $card) {
            $this->assertStringNotContainsString($card['qr_payload'], $logText);
            $this->assertStringNotContainsString(explode('.', $card['qr_payload'])[0], $logText);
        }
    }

    // ---------- limiter ----------

    /** @test */
    public function limiter_lima_per_menit_per_akun_ke_6_429_dan_401_403_tidak_memakai_kuota(): void
    {
        $a = $this->kelas(['Ani'], '1001', 'SDN A');
        $b = $this->kelas(['Beni'], '2001', 'SDN B');
        $hm = $this->fxHeadmaster($a['school'], '5001');

        // Tanpa token (401) dan role salah (403) berulang kali: tidak boleh memakai kuota, tidak berbagi bucket anon.
        for ($i = 0; $i < 6; $i++) {
            auth()->forgetGuards();
            $this->postJson("/api/v1/rombels/{$a['rombel']->id}/qr-cards")->assertStatus(401);
            $this->cards($hm, $a['rombel']->id)->assertStatus(403);
        }

        for ($i = 1; $i <= 5; $i++) {
            $this->cards($a['teacher'], $a['rombel']->id)->assertStatus(200);
        }

        $this->cards($a['teacher'], $a['rombel']->id)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'rate_limit_exceeded');

        // Akun Teacher lain tidak terpengaruh (bukan satu bucket bersama).
        $this->cards($b['teacher'], $b['rombel']->id)->assertStatus(200);
    }

    /** @test */
    public function permintaan_yang_lolos_jwt_dan_role_memakai_kuota_walau_kemudian_403_atau_404(): void
    {
        $k = $this->kelas(['Ani']);

        for ($i = 0; $i < 5; $i++) {
            $this->cards($k['teacher'], 999999)->assertStatus(404);
        }

        $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(429);
    }

    // ---------- parameter diabaikan dan routing ----------

    /** @test */
    public function parameter_tak_dikenal_diabaikan_tidak_ada_mode_cetak_ulang(): void
    {
        $k = $this->kelas(['Ani', 'Budi']);

        $this->cards($k['teacher'], $k['rombel']->id, ['mode' => 'all'], ['mode' => 'all', 'rombel_id' => 123, 'student_ids' => [1]])
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 2);

        $kedua = $this->cards($k['teacher'], $k['rombel']->id, ['mode' => 'all', 'force' => 1], ['mode' => 'all'])
            ->assertStatus(200);

        $this->assertSame([], $kedua->json('data.cards'), 'tidak ada mode cetak ulang semua (DF-04)');
        $this->assertSame(2, $kedua->json('meta.skipped_already_issued'));
    }

    /** @test */
    public function routing_qr_cards_tidak_bentrok_dengan_route_rombels_lain(): void
    {
        $router = app('router');
        $action = fn (string $method, string $uri) => $router->getRoutes()->match(Request::create($uri, $method))->getActionName();

        $this->assertStringContainsString('QrCardController@store', $action('POST', '/api/v1/rombels/12/qr-cards'));
        $this->assertStringContainsString('RombelController', $action('POST', '/api/v1/rombels'));
        $this->assertStringContainsString('RombelController', $action('PATCH', '/api/v1/rombels/12'));
        $this->assertStringContainsString('RombelController', $action('DELETE', '/api/v1/rombels/12'));
        $this->assertStringContainsString('bulk', strtolower($action('POST', '/api/v1/rombels/12/bulk-graduate')));
        $this->assertStringContainsString('HabitGuideController', $action('GET', '/api/v1/rombels/12/habit-guides'));

        // Method lain pada path qr-cards tidak ada; id non-numerik 404 dari routing.
        foreach ([['GET', '/api/v1/rombels/12/qr-cards'], ['PATCH', '/api/v1/rombels/12/qr-cards'], ['POST', '/api/v1/rombels/abc/qr-cards']] as [$method, $uri]) {
            try {
                $action($method, $uri);
                $this->fail("{$method} {$uri} seharusnya tidak cocok dengan route qr-cards");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertContains($e->getStatusCode(), [404, 405]);
            }
        }
    }

    /** @test */
    public function penguncian_baris_siswa_terbit_urut_id_dan_sebelum_qr_tokens_dibaca_ulang(): void
    {
        // Review silang FEAT-QR-001 (Orang 2), penguat 1. Dua koneksi sungguhan tidak bisa dibuat di dalam
        // RefreshDatabase (satu transaksi), jadi yang dibuktikan di sini adalah URUTAN SQL: kunci baris `students`
        // (FOR UPDATE, urut id) terbit SEBELUM `qr_tokens` dibaca ulang. Bila urutannya dibalik, kunci tidak
        // mencegah dua permintaan saling membatalkan token.
        $k = $this->kelas(['Citra', 'Budi', 'Ani']);

        $log = [];
        DB::listen(function ($query) use (&$log) {
            $log[] = ['sql' => strtolower($query->sql), 'bindings' => $query->bindings];
        });

        $this->cards($k['teacher'], $k['rombel']->id)->assertStatus(200);

        $kunci = null;
        $bacaToken = null;
        foreach ($log as $i => $q) {
            if ($kunci === null && str_contains($q['sql'], 'from "students"') && str_contains($q['sql'], 'for update')) {
                $kunci = $i;
            }
            if ($bacaToken === null && str_contains($q['sql'], 'from "qr_tokens"') && str_contains($q['sql'], '"student_id" in')) {
                $bacaToken = $i;
            }
        }

        $this->assertNotNull($kunci, 'tidak ada kueri FOR UPDATE pada tabel students');
        $this->assertNotNull($bacaToken, 'tidak ada pembacaan qr_tokens (eager load) yang terdeteksi');
        $this->assertLessThan($bacaToken, $kunci, 'kunci harus terbit SEBELUM qr_tokens dibaca ulang');

        // Urut id: klausa ORDER BY id pada kueri kunci dan nilai id yang dikunci menaik (mencegah deadlock antar permintaan).
        $this->assertStringContainsString('order by "id" asc', $log[$kunci]['sql']);
        $ids = $log[$kunci]['bindings'];
        $urut = $ids;
        sort($urut);
        $this->assertCount(3, $ids);
        $this->assertSame($urut, $ids, 'id yang dikunci harus menaik');
    }
}
