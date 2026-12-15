<?php

namespace Tests\Feature\Student;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\QrToken;
use App\Models\Rombel;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSchoolFixtures;
use Tests\TestCase;

// FEAT-ADMIN-001 (SoT-Amendment-FEAT-ADMIN-DS01-DS08: DS-03, DS-04, DS-07; Matrix v5.4 DRAF #69, #70, #84).
// Super Admin (global) ditambahkan pada POST /rombels/{rombel_id}/qr-cards dan POST /qr-tokens/{student_id}/regenerate,
// dan melihat qr_regenerated_at pada GET /students (list saja). Keputusan pemilik: regenerate satuan oleh Super Admin
// hanya untuk siswa active (poin 4); throttle tetap 5/menit (poin 5); Teacher tidak berubah (rombel lain di sekolah
// yang sama 403, sekolah lain atau tidak ada 404). Keputusan 13 Des 2026 (opsi C) menggantikan poin 3: kartu sekelas
// hanya untuk assignment active pada Academic Year yang is_active; rombel tahun ajaran lama = 200 dengan cards: [].
//
// STATUS EKSEKUSI: lihat docs/team-log/FEAT-ADMIN-001.md.
class SuperAdminQrTest extends TestCase
{
    use RefreshDatabase, CreatesSchoolFixtures;

    protected function kelas(string $schoolName, string $nip, array $names = ['Citra', 'Budi', 'Ani'], bool $tahunAktif = true): array
    {
        $school = School::create(['name' => $schoolName, 'kecamatan' => 'Cileunyi', 'kabupaten' => 'Kabupaten Bandung']);
        $year = $this->fxAcademicYear($school);
        if (!$tahunAktif) {
            $year->update(['is_active' => false]);
        }
        $rombel = $this->fxRombel($school, $year, 'VII-A');
        $teacher = $this->fxTeacher($school, $nip);
        $this->fxTeacherAssignment($teacher->teacher, $rombel);

        $students = [];
        foreach ($names as $i => $name) {
            $student = $this->fxStudent($school, $nip . sprintf('%04d', $i))->student;
            $student->update(['fullname' => $name]);
            $this->fxStudentAssignment($student, $rombel);
            QrToken::create(['student_id' => $student->id, 'token_hash' => Hash::make((string) Str::uuid())]);
            $students[] = $student->fresh();
        }

        return compact('school', 'rombel', 'teacher', 'students');
    }

    protected function req(User $user, string $method, string $uri)
    {
        auth()->forgetGuards();
        $token = $this->fxToken($user);
        auth()->forgetGuards();

        return $this->json($method, $uri, [], ['Authorization' => "Bearer {$token}"]);
    }

    protected function cards(User $user, int $rombelId)
    {
        return $this->req($user, 'POST', "/api/v1/rombels/{$rombelId}/qr-cards");
    }

    protected function regenerate(User $user, int $studentId)
    {
        return $this->req($user, 'POST', "/api/v1/qr-tokens/{$studentId}/regenerate");
    }

    // ---------- kartu sekelas ----------

    /** @test */
    public function super_admin_qr_cards_rombel_sekolah_mana_pun_hasilnya_sama_dengan_teacher(): void
    {
        $a = $this->kelas('SDN A', '1001');
        $b = $this->kelas('SDN B', '2001');
        $sa = $this->fxSuperAdmin('sa_adm');

        $viaTeacher = $this->cards($a['teacher'], $a['rombel']->id)->assertStatus(200);
        $viaSa = $this->cards($sa, $b['rombel']->id)->assertStatus(200);

        // Bentuk identik: kunci, urutan kartu (fullname ASC), meta, school.
        $this->assertSame(array_keys($viaTeacher->json('data')), array_keys($viaSa->json('data')));
        $this->assertSame(['rombel', 'school', 'cards'], array_keys($viaSa->json('data')));
        $this->assertSame(['id', 'name', 'kecamatan', 'kabupaten'], array_keys($viaSa->json('data.school')));
        $this->assertSame($b['school']->id, $viaSa->json('data.school.id'));
        $this->assertSame(['Ani', 'Budi', 'Citra'], array_column($viaSa->json('data.cards'), 'fullname'));
        $this->assertSame($viaTeacher->json('meta'), $viaSa->json('meta'));
        $this->assertSame(['total' => 3, 'skipped_already_issued' => 0], $viaSa->json('meta'));
        $this->assertStringContainsString('no-store', $viaSa->headers->get('Cache-Control'));

        foreach ($b['students'] as $s) {
            $this->assertNotNull(QrToken::where('student_id', $s->id)->first()->regenerated_at);
        }
    }

    /** @test */
    public function super_admin_data_rombel_memuat_grade_level_sama_dengan_teacher_feat_qr_002(): void
    {
        $a = $this->kelas('SDN A', '1001');
        $b = $this->kelas('SDN B', '2001');
        $a['rombel']->update(['grade_level' => 5]);
        $b['rombel']->update(['grade_level' => 6]);
        $sa = $this->fxSuperAdmin('sa_adm');

        $viaTeacher = $this->cards($a['teacher'], $a['rombel']->id)->assertStatus(200);
        $viaSa = $this->cards($sa, $b['rombel']->id)->assertStatus(200);

        $this->assertSame(['id', 'name', 'grade_level'], array_keys($viaSa->json('data.rombel')));
        $this->assertSame(array_keys($viaTeacher->json('data.rombel')), array_keys($viaSa->json('data.rombel')));
        $this->assertSame(6, $viaSa->json('data.rombel.grade_level'), 'integer, bukan string');
        $this->assertSame(5, $viaTeacher->json('data.rombel.grade_level'));
        $this->assertSame(['rombel', 'school', 'cards'], array_keys($viaSa->json('data')));
        $this->assertSame(['total' => 3, 'skipped_already_issued' => 0], $viaSa->json('meta'));
    }

    /** @test */
    public function super_admin_grade_level_tidak_menambah_query_rombels_dan_tidak_per_baris_feat_qr_002(): void
    {
        $sa = $this->fxSuperAdmin('sa_adm');

        $hitung = function (array $k) use ($sa): int {
            auth()->forgetGuards();
            $token = $this->fxToken($sa);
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

        $kecil = $this->kelas('SDN Kecil', '1001', ['Ani', 'Budi']);
        $besar = $this->kelas('SDN Besar', '2001', ['Ani', 'Budi', 'Citra', 'Dedi', 'Eka']);
        $besar['rombel']->update(['grade_level' => 9]);

        $a = $hitung($kecil);
        $b = $hitung($besar);

        $this->assertSame(1, $a, 'hanya satu query ke rombels (Rombel::find); grade_level dari model yang sama');
        $this->assertSame($a, $b, 'jumlah query rombels tidak bergantung pada jumlah siswa atau grade_level');
    }

    /** @test */
    public function super_admin_qr_payload_lolos_login_qr_dan_audit_beraktor_super_admin(): void
    {
        $k = $this->kelas('SDN A', '1001', ['Ani', 'Budi']);
        $sa = $this->fxSuperAdmin('sa_adm');

        $cards = $this->cards($sa, $k['rombel']->id)->assertStatus(200)->json('data.cards');

        auth()->forgetGuards();
        $this->postJson('/api/v1/auth/login/student/qr', ['qr_payload' => $cards[0]['qr_payload']])->assertStatus(200);

        $logs = AuditLog::orderBy('id')->get();
        $this->assertCount(2, $logs);
        foreach ($logs as $log) {
            $this->assertSame('qr_regenerate', $log->action);
            $this->assertSame($sa->id, (int) $log->actor_user_id);
        }
        $this->assertEqualsCanonicalizing(
            array_map(fn ($s) => $s->user_id, $k['students']),
            $logs->pluck('target_user_id')->map(fn ($v) => (int) $v)->all()
        );
    }

    /** @test */
    public function super_admin_rombel_tahun_ajaran_lama_200_kosong_tanpa_token_berubah_dan_rombel_tidak_ada_404(): void
    {
        $k = $this->kelas('SDN A', '1001', ['Ani'], tahunAktif: false);
        $sa = $this->fxSuperAdmin('sa_adm');
        $hashSebelum = QrToken::where('student_id', $k['students'][0]->id)->value('token_hash');

        $this->cards($sa, $k['rombel']->id)
            ->assertStatus(200)
            ->assertJsonPath('data.cards', [])
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.skipped_already_issued', 0);

        $qr = QrToken::where('student_id', $k['students'][0]->id)->first();
        $this->assertSame($hashSebelum, $qr->token_hash);
        $this->assertNull($qr->regenerated_at);
        $this->assertSame(0, AuditLog::where('action', 'qr_regenerate')->count());

        $this->cards($sa, 999999)->assertStatus(404)->assertJsonPath('error.code', 'not_found');
    }

    /** @test */
    public function super_admin_siswa_dengan_assignment_aktif_di_tahun_lama_dan_baru_hanya_lewat_rombel_tahun_aktif(): void
    {
        $k = $this->kelas('SDN A', '1001', ['Ani']);
        $sa = $this->fxSuperAdmin('sa_adm');
        $siswa = $k['students'][0];

        // Tahun ajaran lama (tidak aktif) dengan rombel dan assignment siswa yang MASIH 'active' (tidak ditutup saat
        // tahun ajaran baru diaktifkan; DB Design 5.9 membolehkan active di beberapa tahun ajaran).
        $tahunLama = AcademicYear::create([
            'school_id' => $k['school']->id, 'name' => '2025/2026',
            'start_date' => '2025-07-01', 'end_date' => '2026-06-30', 'is_active' => false,
        ]);
        $rombelLama = $this->fxRombel($k['school'], $tahunLama, 'VI-A');
        $this->fxStudentAssignment($siswa, $rombelLama);

        $this->cards($sa, $rombelLama->id)
            ->assertStatus(200)
            ->assertJsonPath('data.cards', [])
            ->assertJsonPath('meta.total', 0);
        $this->assertNull(QrToken::where('student_id', $siswa->id)->value('regenerated_at'));

        $this->cards($sa, $k['rombel']->id)
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.cards.0.student_id', $siswa->id);
    }

    /** @test */
    public function super_admin_sekolah_tanpa_tahun_ajaran_aktif_menghasilkan_kartu_kosong(): void
    {
        $k = $this->kelas('SDN A', '1001', ['Ani'], tahunAktif: false);
        $sa = $this->fxSuperAdmin('sa_adm');

        $this->assertSame(0, AcademicYear::where('school_id', $k['school']->id)->where('is_active', true)->count());
        $this->cards($sa, $k['rombel']->id)->assertStatus(200)->assertJsonPath('meta.total', 0);
    }

    /** @test */
    public function super_admin_hanya_siswa_belum_punya_qr_dan_panggilan_kedua_kosong(): void
    {
        $k = $this->kelas('SDN A', '1001', ['Ani', 'Budi']);
        $sa = $this->fxSuperAdmin('sa_adm');
        $k['students'][0]->update(['status' => 'inactive']);

        $this->cards($sa, $k['rombel']->id)->assertStatus(200)->assertJsonPath('meta.total', 1);
        $this->cards($sa, $k['rombel']->id)->assertStatus(200)
            ->assertJsonPath('data.cards', [])->assertJsonPath('meta.skipped_already_issued', 1);
    }

    /** @test */
    public function headmaster_dan_student_403_pada_kedua_endpoint_dan_tidak_ada_yang_berubah(): void
    {
        $k = $this->kelas('SDN A', '1001', ['Ani']);
        $hm = $this->fxHeadmaster($k['school'], '3001');
        $studentUser = $k['students'][0]->user;

        foreach ([$hm, $studentUser] as $user) {
            $this->cards($user, $k['rombel']->id)->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
            $this->regenerate($user, $k['students'][0]->id)->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
        }

        $this->assertSame(0, QrToken::whereNotNull('regenerated_at')->count());
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function teacher_tidak_berubah_rombel_lain_sekolah_sama_403_sekolah_lain_dan_tidak_ada_404(): void
    {
        $a = $this->kelas('SDN A', '1001', ['Ani']);
        $b = $this->kelas('SDN B', '2001', ['Budi']);
        $this->fxSuperAdmin('sa_adm'); // keberadaan Super Admin tidak melebarkan scope Teacher

        $lain = $this->fxRombel($a['school'], $a['rombel']->academicYear ?? $this->fxAcademicYear($a['school'], '2027/2028'), 'VII-B');

        $this->cards($a['teacher'], $lain->id)->assertStatus(403);
        $this->cards($a['teacher'], $b['rombel']->id)->assertStatus(404);
        $this->cards($a['teacher'], 999999)->assertStatus(404);
        $this->regenerate($a['teacher'], $b['students'][0]->id)->assertStatus(403);
        $this->assertSame(0, QrToken::whereNotNull('regenerated_at')->count());
    }

    /** @test */
    public function throttle_super_admin_tetap_lima_per_menit_per_akun(): void
    {
        $k = $this->kelas('SDN A', '1001', ['Ani']);
        $sa = $this->fxSuperAdmin('sa_adm');
        $sa2 = $this->fxSuperAdmin('sa_adm2');

        for ($i = 0; $i < 5; $i++) {
            $this->cards($sa, $k['rombel']->id)->assertStatus(200);
        }
        $this->cards($sa, $k['rombel']->id)->assertStatus(429)->assertJsonPath('error.code', 'rate_limit_exceeded');
        $this->cards($sa2, $k['rombel']->id)->assertStatus(200); // akun lain tidak terpengaruh
    }

    // ---------- regenerate satuan ----------

    /** @test */
    public function super_admin_regenerate_siswa_sekolah_mana_pun_audit_aktor_super_admin_token_lama_mati(): void
    {
        $k = $this->kelas('SDN A', '1001', ['Ani']);
        $sa = $this->fxSuperAdmin('sa_adm');
        $student = $k['students'][0];

        $p1 = $this->regenerate($sa, $student->id)->assertStatus(200)->json('data.qr_payload');
        $p2 = $this->regenerate($sa, $student->id)->assertStatus(200)->json('data.qr_payload');
        $this->assertNotSame($p1, $p2);

        auth()->forgetGuards();
        $this->postJson('/api/v1/auth/login/student/qr', ['qr_payload' => $p1])->assertStatus(401);
        auth()->forgetGuards();
        $this->postJson('/api/v1/auth/login/student/qr', ['qr_payload' => $p2])->assertStatus(200);

        $logs = AuditLog::orderBy('id')->get();
        $this->assertCount(2, $logs);
        foreach ($logs as $log) {
            $this->assertSame('qr_regenerate', $log->action);
            $this->assertSame($sa->id, (int) $log->actor_user_id);
            $this->assertSame($student->user_id, (int) $log->target_user_id);
        }
    }

    /** @test */
    public function super_admin_regenerate_siswa_inactive_graduated_403_tidak_ada_404_dan_tidak_ada_perubahan(): void
    {
        $k = $this->kelas('SDN A', '1001', ['Ani', 'Budi']);
        $sa = $this->fxSuperAdmin('sa_adm');
        $k['students'][0]->update(['status' => 'inactive']);
        $k['students'][1]->update(['status' => 'graduated']);

        foreach ($k['students'] as $s) {
            $this->regenerate($sa, $s->id)->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
        }
        $this->regenerate($sa, 999999)->assertStatus(404)->assertJsonPath('error.code', 'not_found');

        $this->assertSame(0, QrToken::whereNotNull('regenerated_at')->count());
        $this->assertSame(0, AuditLog::count());
    }

    // ---------- qr_regenerated_at ----------

    /** @test */
    public function super_admin_melihat_qr_regenerated_at_di_list_saja_format_sama_dengan_teacher(): void
    {
        $k = $this->kelas('SDN A', '1001', ['Ani', 'Budi']);
        $sa = $this->fxSuperAdmin('sa_adm');
        $this->regenerate($sa, $k['students'][0]->id)->assertStatus(200);

        $rowsSa = collect($this->req($sa, 'GET', '/api/v1/students')->assertStatus(200)->json('data'))->keyBy('id');
        $rowsT = collect($this->req($k['teacher'], 'GET', '/api/v1/students')->assertStatus(200)->json('data'))->keyBy('id');

        $this->assertCount(2, $rowsSa);
        $at = $rowsSa[$k['students'][0]->id]['qr_regenerated_at'];
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $at);
        $this->assertSame($rowsT[$k['students'][0]->id]['qr_regenerated_at'], $at);
        $this->assertNull($rowsSa[$k['students'][1]->id]['qr_regenerated_at']);

        // Bukan di GET /students/{id}.
        $this->req($sa, 'GET', "/api/v1/students/{$k['students'][0]->id}")->assertStatus(200)
            ->assertJsonMissingPath('data.qr_regenerated_at');
    }

    /** @test */
    public function list_super_admin_tanpa_n_plus_satu_jumlah_query_tetap(): void
    {
        $sa = $this->fxSuperAdmin('sa_adm');
        $k = $this->kelas('SDN A', '1001', ['Ani', 'Budi']);

        $hitung = function () use ($sa): int {
            $this->req($sa, 'GET', '/api/v1/students')->assertStatus(200); // pemanasan
            auth()->forgetGuards();
            $token = $this->fxToken($sa);
            auth()->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/v1/students', ['Authorization' => "Bearer {$token}"])->assertStatus(200);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $dua = $hitung();
        foreach (['Cici', 'Dedi', 'Eka', 'Fani'] as $i => $nama) {
            $s = $this->fxStudent($k['school'], '9' . $i . '00000')->student;
            $s->update(['fullname' => $nama]);
            $this->fxStudentAssignment($s, $k['rombel']);
            QrToken::create(['student_id' => $s->id, 'token_hash' => Hash::make((string) Str::uuid())]);
        }

        $this->assertSame($dua, $hitung(), 'jumlah query list tidak boleh naik dengan jumlah siswa');
    }

    /** @test */
    public function route_tetap_dua_dan_tidak_ada_endpoint_qr_baru(): void
    {
        $uris = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($r) => str_contains($r->uri(), 'qr-'))
            ->map(fn ($r) => implode('|', $r->methods()) . ' ' . $r->uri())
            ->filter(fn ($s) => !str_starts_with($s, 'HEAD'))
            ->values()->sort()->values()->all();

        $this->assertSame([
            'POST api/v1/qr-tokens/{studentId}/regenerate',
            'POST api/v1/rombels/{rombel_id}/qr-cards',
        ], collect($uris)->map(fn ($s) => str_replace('POST|', 'POST ', $s))->sort()->values()->all());
    }
}
