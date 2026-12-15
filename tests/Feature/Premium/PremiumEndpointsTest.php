<?php

namespace Tests\Feature\Premium;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Rombel;
use App\Models\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PREM-001 (addendum FEAT-Premium bagian 3, 5, 6; Matrix #72, #74): endpoint pengaturan premium (Super Admin),
// audit per tingkat, bulk atomik, dan GET /schools/{school_id}/rombels. Waktu dibekukan (PremiumTestHelpers).
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP; jalankan php artisan test lalu laporkan hasilnya.

class PremiumEndpointsTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
    }

    private const FUTURE = '2027-01-31T16:59:59Z';

    // ---------------------------------------------------------------- akses

    /** @test */
    public function semua_endpoint_hanya_super_admin_role_lain_403_tanpa_token_401(): void
    {
        $w = $this->world();
        $sid = $w['student']->id;

        $cases = [
            ['PATCH', "/api/v1/students/{$sid}/premium", ['premium_until' => null]],
            ['PATCH', "/api/v1/rombels/{$w['rombel']->id}/premium", ['premium_until' => null]],
            ['PATCH', "/api/v1/schools/{$w['school']->id}/premium", ['premium_until' => null]],
            ['POST', '/api/v1/students/premium/bulk', ['student_ids' => [$sid], 'premium_until' => null]],
            ['GET', "/api/v1/schools/{$w['school']->id}/rombels", []],
        ];

        foreach ($cases as [$method, $uri, $body]) {
            foreach (['hm', 'teacher', 'studentUser'] as $role) {
                $r = $this->api($method, $uri, $w[$role], $body);
                $r->assertStatus(403);
                $this->assertSame('forbidden', $r->json('error.code'), "{$method} {$uri} sebagai {$role}");
            }

            $this->api($method, $uri, null, $body)->assertStatus(401);
            $this->api($method, $uri, $w['sa'], $body)->assertStatus(200);
        }

        $this->assertSame(0, AuditLog::count(), 'null pada nilai yang sudah null = tanpa perubahan = tanpa audit');
    }

    // ---------------------------------------------------------------- siswa

    /** @test */
    public function set_premium_siswa_200_bentuk_respons_dan_audit_lengkap(): void
    {
        $w = $this->world();
        $s = $w['student'];

        $r = $this->api('PATCH', "/api/v1/students/{$s->id}/premium", $w['sa'], ['premium_until' => self::FUTURE]);

        $r->assertStatus(200)->assertExactJson(['data' => [
            'student_id'              => $s->id,
            'premium_until'           => self::FUTURE,
            'is_premium'              => true,
            'effective_premium_until' => self::FUTURE,
        ]]);

        $this->assertSame('2027-01-31 16:59:59', $this->rawUntil('students', $s->id));

        $log = AuditLog::where('action', 'student_premium_update')->sole();
        $this->assertSame($w['sa']->id, $log->actor_user_id);
        $this->assertSame($w['studentUser']->id, $log->target_user_id, 'target = users.id siswa');
        $this->assertSame('student', $log->entity_type);
        $this->assertSame($s->id, (int) $log->entity_id, 'entity_id = students.id');
    }

    /** @test */
    public function offset_waktu_disimpan_sebagai_utc(): void
    {
        $w = $this->world();

        $r = $this->api('PATCH', "/api/v1/students/{$w['student']->id}/premium", $w['sa'], ['premium_until' => '2027-02-01T00:00:00+07:00']);

        $r->assertStatus(200);
        $this->assertSame('2027-01-31T17:00:00Z', $r->json('data.premium_until'));
        $this->assertSame('2027-01-31 17:00:00', $this->rawUntil('students', $w['student']->id));
    }

    /** @test */
    public function nilai_masa_lalu_diterima_dan_berarti_tidak_aktif(): void
    {
        $w = $this->world();

        $r = $this->api('PATCH', "/api/v1/students/{$w['student']->id}/premium", $w['sa'], ['premium_until' => '2020-01-01T00:00:00Z']);

        $r->assertStatus(200);
        $this->assertSame('2020-01-01T00:00:00Z', $r->json('data.premium_until'));
        $this->assertFalse($r->json('data.is_premium'));
        $this->assertNull($r->json('data.effective_premium_until'));
    }

    /** @test */
    public function null_mencabut_tingkat_siswa_tetapi_premium_dari_tingkat_lain_tetap(): void
    {
        $w = $this->world();
        $this->setUntil('students', $w['student']->id, $this->t()->addDays(10));
        $this->setUntil('schools', $w['school']->id, $this->t()->addDays(20));

        $r = $this->api('PATCH', "/api/v1/students/{$w['student']->id}/premium", $w['sa'], ['premium_until' => null]);

        $r->assertStatus(200);
        $this->assertNull($r->json('data.premium_until'), 'premium_until = tingkat siswa saja');
        $this->assertTrue($r->json('data.is_premium'), 'sekolah masih aktif');
        $this->assertSame('2026-12-30T03:00:00Z', $r->json('data.effective_premium_until'));
        $this->assertNull($this->rawUntil('students', $w['student']->id));
        $this->assertSame(1, AuditLog::where('action', 'student_premium_update')->count());
    }

    /** @test */
    public function nilai_sama_200_tanpa_audit_nilai_beda_diaudit(): void
    {
        $w = $this->world();
        $uri = "/api/v1/students/{$w['student']->id}/premium";

        $this->api('PATCH', $uri, $w['sa'], ['premium_until' => self::FUTURE])->assertStatus(200);
        $this->assertSame(1, AuditLog::count());

        // Instan UTC identik walau ditulis dengan offset lain = sama.
        $this->api('PATCH', $uri, $w['sa'], ['premium_until' => '2027-01-31T23:59:59+07:00'])->assertStatus(200);
        $this->api('PATCH', $uri, $w['sa'], ['premium_until' => self::FUTURE])->assertStatus(200);
        $this->assertSame(1, AuditLog::count(), 'nilai yang sama tidak menambah audit');

        $this->api('PATCH', $uri, $w['sa'], ['premium_until' => '2027-02-01T00:00:00Z'])->assertStatus(200);
        $this->assertSame(2, AuditLog::count());
    }

    /** @test */
    public function siswa_tidak_ada_404_dan_id_bukan_angka_404_tanpa_audit(): void
    {
        $w = $this->world();

        $this->api('PATCH', '/api/v1/students/999999/premium', $w['sa'], ['premium_until' => self::FUTURE])->assertStatus(404);
        $this->api('PATCH', '/api/v1/students/abc/premium', $w['sa'], ['premium_until' => self::FUTURE])->assertStatus(404);
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function format_salah_atau_field_hilang_422_tanpa_perubahan_dan_tanpa_audit(): void
    {
        $w = $this->world();
        $uri = "/api/v1/students/{$w['student']->id}/premium";

        $bad = [
            '2027-01-31',                 // tanpa jam dan zona
            '2027-01-31T10:00:00',        // tanpa zona waktu
            '2027-01-31 10:00:00Z',       // spasi, bukan T
            '2027-02-30T10:00:00Z',       // tanggal tidak nyata
            '2027-01-31T25:00:00Z',       // jam tidak nyata
            'abc',
            '',                           // kosong TIDAK boleh diam-diam menjadi null (mencabut premium)
            '   ',
            20270131,
            true,
            ['2027-01-31T10:00:00Z'],
        ];

        foreach ($bad as $i => $value) {
            $r = $this->api('PATCH', $uri, $w['sa'], ['premium_until' => $value]);
            $r->assertStatus(422);
            $this->assertSame('validation_failed', $r->json('error.code'), "nilai #{$i}");
            $this->assertSame('premium_until', $r->json('error.details.0.field'), "nilai #{$i}");
        }

        $r = $this->api('PATCH', $uri, $w['sa'], []);
        $r->assertStatus(422);
        $this->assertSame('validation_failed', $r->json('error.code'));

        $this->assertNull($this->rawUntil('students', $w['student']->id));
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function string_kosong_tidak_mencabut_premium_yang_sedang_aktif(): void
    {
        $w = $this->world();
        $this->setUntil('students', $w['student']->id, $this->t()->addDays(10));

        $this->api('PATCH', "/api/v1/students/{$w['student']->id}/premium", $w['sa'], ['premium_until' => ''])->assertStatus(422);

        $this->assertNotNull($this->rawUntil('students', $w['student']->id));
    }

    /** @test */
    public function perubahan_berlaku_pada_request_berikutnya_dengan_token_yang_sama(): void
    {
        $w = $this->world();
        $headers = ['Authorization' => 'Bearer ' . $this->fxToken($w['studentUser'])];

        $before = $this->getJson('/api/v1/auth/me', $headers);
        $before->assertStatus(200);
        $this->assertFalse($before->json('data.is_premium'));

        // Status premium diubah di database (JWT tidak memuat status premium); token SAMA, tanpa login ulang.
        $this->setUntil('students', $w['student']->id, $this->t()->addDays(10));

        $after = $this->getJson('/api/v1/auth/me', $headers);
        $after->assertStatus(200);
        $this->assertTrue($after->json('data.is_premium'));
        $this->assertSame('2026-12-20T03:00:00Z', $after->json('data.premium_until'));

        // Jalur penuh lewat endpoint Super Admin: setiap panggilan login sendiri (token lama dari user lain
        // tidak dipakai ulang; pemakaian ulang lintas user di satu proses test menghasilkan 401 di harness).
        $this->api('PATCH', "/api/v1/students/{$w['student']->id}/premium", $w['sa'], ['premium_until' => null])->assertStatus(200);
        $this->assertFalse($this->api('GET', '/api/v1/auth/me', $w['studentUser'])->json('data.is_premium'));

        $this->api('PATCH', "/api/v1/students/{$w['student']->id}/premium", $w['sa'], ['premium_until' => self::FUTURE])->assertStatus(200);
        $me = $this->api('GET', '/api/v1/auth/me', $w['studentUser']);
        $this->assertTrue($me->json('data.is_premium'));
        $this->assertSame(self::FUTURE, $me->json('data.premium_until'));
    }

    // ---------------------------------------------------------------- rombel dan sekolah

    /** @test */
    public function set_premium_rombel_respons_dan_audit_dengan_identitas_entitas(): void
    {
        $w = $this->world();
        $id = $w['rombel']->id;

        $r = $this->api('PATCH', "/api/v1/rombels/{$id}/premium", $w['sa'], ['premium_until' => self::FUTURE]);

        $r->assertStatus(200)->assertExactJson(['data' => ['rombel_id' => $id, 'premium_until' => self::FUTURE]]);
        $this->assertSame('2027-01-31 16:59:59', $this->rawUntil('rombels', $id));

        $log = AuditLog::where('action', 'rombel_premium_update')->sole();
        $this->assertSame($w['sa']->id, $log->actor_user_id);
        $this->assertNull($log->target_user_id);
        $this->assertSame('rombel', $log->entity_type);
        $this->assertSame($id, (int) $log->entity_id);

        // sama = tanpa audit tambahan; null mencabut dan diaudit
        $this->api('PATCH', "/api/v1/rombels/{$id}/premium", $w['sa'], ['premium_until' => self::FUTURE])->assertStatus(200);
        $this->assertSame(1, AuditLog::count());
        $this->api('PATCH', "/api/v1/rombels/{$id}/premium", $w['sa'], ['premium_until' => null])->assertStatus(200);
        $this->assertNull($this->rawUntil('rombels', $id));
        $this->assertSame(2, AuditLog::count());
    }

    /** @test */
    public function set_premium_sekolah_respons_dan_audit_dengan_identitas_entitas(): void
    {
        $w = $this->world();
        $id = $w['school']->id;

        $r = $this->api('PATCH', "/api/v1/schools/{$id}/premium", $w['sa'], ['premium_until' => self::FUTURE]);

        $r->assertStatus(200)->assertExactJson(['data' => ['school_id' => $id, 'premium_until' => self::FUTURE]]);
        $this->assertSame('2027-01-31 16:59:59', $this->rawUntil('schools', $id));

        $log = AuditLog::where('action', 'school_premium_update')->sole();
        $this->assertSame($w['sa']->id, $log->actor_user_id);
        $this->assertNull($log->target_user_id);
        $this->assertSame('school', $log->entity_type);
        $this->assertSame($id, (int) $log->entity_id);
    }

    /** @test */
    public function rombel_dan_sekolah_tidak_ada_404_dan_format_salah_422(): void
    {
        $w = $this->world();

        $this->api('PATCH', '/api/v1/rombels/999999/premium', $w['sa'], ['premium_until' => self::FUTURE])->assertStatus(404);
        $this->api('PATCH', '/api/v1/schools/999999/premium', $w['sa'], ['premium_until' => self::FUTURE])->assertStatus(404);
        $this->api('PATCH', "/api/v1/rombels/{$w['rombel']->id}/premium", $w['sa'], ['premium_until' => 'besok'])->assertStatus(422);
        $this->api('PATCH', "/api/v1/schools/{$w['school']->id}/premium", $w['sa'], [])->assertStatus(422);
        $this->assertSame(0, AuditLog::count());
    }

    // ---------------------------------------------------------------- bulk

    /** @test */
    public function bulk_menghitung_updated_dan_unchanged_satu_audit_per_siswa_yang_berubah(): void
    {
        $w = $this->world();
        $s2 = $this->extraStudent($w['school'], '3002');
        $s3 = $this->extraStudent($w['school'], '3003');
        $this->setUntil('students', $s2->id, '2027-01-31 16:59:59'); // sudah bernilai sama

        $r = $this->api('POST', '/api/v1/students/premium/bulk', $w['sa'], [
            'student_ids'   => [$w['student']->id, $s2->id, $s3->id],
            'premium_until' => self::FUTURE,
        ]);

        $r->assertStatus(200)->assertExactJson(['data' => ['updated' => 2, 'unchanged' => 1]]);

        foreach ([$w['student'], $s2, $s3] as $s) {
            $this->assertSame('2027-01-31 16:59:59', $this->rawUntil('students', $s->id));
        }

        $logs = AuditLog::where('action', 'student_premium_update')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame([$w['student']->id, $s3->id], $logs->pluck('entity_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([$w['studentUser']->id, $s3->user_id], $logs->pluck('target_user_id')->all());
        $this->assertSame(['student', 'student'], $logs->pluck('entity_type')->all());
        $this->assertSame([$w['sa']->id, $w['sa']->id], $logs->pluck('actor_user_id')->all());
    }

    /** @test */
    public function bulk_atomik_id_tidak_ada_422_tanpa_efek_parsial(): void
    {
        $w = $this->world();
        $s3 = $this->extraStudent($w['school'], '3003');

        $r = $this->api('POST', '/api/v1/students/premium/bulk', $w['sa'], [
            'student_ids'   => [$w['student']->id, 999999, $s3->id],
            'premium_until' => self::FUTURE,
        ]);

        $r->assertStatus(422);
        $this->assertSame('validation_failed', $r->json('error.code'));
        $this->assertSame('student_ids.1', $r->json('error.details.0.field'));
        $this->assertSame('not_found', $r->json('error.details.0.reason'));
        $this->assertCount(1, $r->json('error.details'));

        $this->assertNull($this->rawUntil('students', $w['student']->id));
        $this->assertNull($this->rawUntil('students', $s3->id));
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function bulk_batas_200_diterima_dan_201_ditolak(): void
    {
        $w = $this->world();

        // Tepat 200 id (semua tidak ada): lolos aturan jumlah, lalu ditolak karena not_found (bukan karena jumlah).
        $r200 = $this->api('POST', '/api/v1/students/premium/bulk', $w['sa'], [
            'student_ids' => range(900001, 900200), 'premium_until' => self::FUTURE,
        ]);
        $r200->assertStatus(422);
        $this->assertCount(200, $r200->json('error.details'));
        $this->assertSame('not_found', $r200->json('error.details.199.reason'));
        $this->assertSame('student_ids.199', $r200->json('error.details.199.field'));

        $r201 = $this->api('POST', '/api/v1/students/premium/bulk', $w['sa'], [
            'student_ids' => range(900001, 900201), 'premium_until' => self::FUTURE,
        ]);
        $r201->assertStatus(422);
        $this->assertSame('validation_failed', $r201->json('error.code'));
        $this->assertSame('student_ids', $r201->json('error.details.0.field'));
    }

    /** @test */
    public function bulk_menolak_daftar_kosong_duplikat_bentuk_salah_dan_field_hilang(): void
    {
        $w = $this->world();
        $id = $w['student']->id;

        $invalid = [
            ['student_ids' => [], 'premium_until' => self::FUTURE],
            ['student_ids' => [$id, $id], 'premium_until' => self::FUTURE],
            ['student_ids' => $id, 'premium_until' => self::FUTURE],
            ['student_ids' => ['x'], 'premium_until' => self::FUTURE],
            ['premium_until' => self::FUTURE],
            ['student_ids' => [$id]],
            ['student_ids' => [$id], 'premium_until' => 'besok'],
            ['student_ids' => [$id], 'premium_until' => ''],
        ];

        foreach ($invalid as $i => $body) {
            $r = $this->api('POST', '/api/v1/students/premium/bulk', $w['sa'], $body);
            $r->assertStatus(422);
            $this->assertSame('validation_failed', $r->json('error.code'), "kasus #{$i}");
        }

        $this->assertNull($this->rawUntil('students', $id));
        $this->assertSame(0, AuditLog::count());
    }

    // ---------------------------------------------------------------- GET /schools/{school_id}/rombels

    private function rombelList(array $w, string $query = '', ?int $schoolId = null)
    {
        return $this->api('GET', '/api/v1/schools/' . ($schoolId ?? $w['school']->id) . '/rombels' . $query, $w['sa']);
    }

    /** @test */
    public function daftar_rombel_bawaan_tahun_aktif_urutan_dan_bentuk_item(): void
    {
        $w = $this->world(); // VII-A (grade 7)
        $b7 = Rombel::create(['school_id' => $w['school']->id, 'academic_year_id' => $w['year']->id, 'name' => 'VII-B', 'grade_level' => 7]);
        $a8 = Rombel::create(['school_id' => $w['school']->id, 'academic_year_id' => $w['year']->id, 'name' => 'VIII-A', 'grade_level' => 8]);
        $a6 = Rombel::create(['school_id' => $w['school']->id, 'academic_year_id' => $w['year']->id, 'name' => 'VI-A', 'grade_level' => 6]);

        $old = AcademicYear::create([
            'school_id' => $w['school']->id, 'name' => '2025/2026',
            'start_date' => '2025-07-01', 'end_date' => '2026-06-30', 'is_active' => false,
        ]);
        Rombel::create(['school_id' => $w['school']->id, 'academic_year_id' => $old->id, 'name' => 'IX-A', 'grade_level' => 9]);

        $this->setUntil('rombels', $b7->id, '2027-01-31 16:59:59');

        $r = $this->rombelList($w);
        $r->assertStatus(200);

        $this->assertSame(['VI-A', 'VII-A', 'VII-B', 'VIII-A'], array_column($r->json('data'), 'name'), 'grade_level, name, id; tahun lama tidak ikut');
        // FEAT-ADMIN-003 (DS-06): lima kunci lama dan urutannya tetap; tiga kunci baru ditambahkan di akhir.
        $this->assertSame(['id', 'name', 'grade_level', 'academic_year_id', 'premium_until', 'wali_kelas', 'student_count', 'qr_pending_count'], array_keys($r->json('data.2')));
        $this->assertSame(self::FUTURE, $r->json('data.2.premium_until'));
        $this->assertNull($r->json('data.1.premium_until'));
        $this->assertSame(['page' => 1, 'per_page' => 20, 'total' => 4, 'total_pages' => 1], $r->json('meta'));
    }

    /** @test */
    public function daftar_rombel_dengan_academic_year_id_eksplisit(): void
    {
        $w = $this->world();
        $old = AcademicYear::create([
            'school_id' => $w['school']->id, 'name' => '2025/2026',
            'start_date' => '2025-07-01', 'end_date' => '2026-06-30', 'is_active' => false,
        ]);
        Rombel::create(['school_id' => $w['school']->id, 'academic_year_id' => $old->id, 'name' => 'IX-A', 'grade_level' => 9]);

        $r = $this->rombelList($w, "?academic_year_id={$old->id}");

        $r->assertStatus(200);
        $this->assertSame(['IX-A'], array_column($r->json('data'), 'name'));
    }

    /** @test */
    public function sekolah_tanpa_tahun_ajaran_aktif_menghasilkan_daftar_kosong(): void
    {
        $w = $this->world();
        $empty = $this->fxSchool('SD Kosong');

        $r = $this->rombelList($w, '', $empty->id);

        $r->assertStatus(200);
        $this->assertSame([], $r->json('data'));
        $this->assertSame(0, $r->json('meta.total'));

        // Hanya ada tahun ajaran TIDAK aktif: juga kosong.
        AcademicYear::create([
            'school_id' => $empty->id, 'name' => '2025/2026',
            'start_date' => '2025-07-01', 'end_date' => '2026-06-30', 'is_active' => false,
        ]);
        $this->assertSame([], $this->rombelList($w, '', $empty->id)->json('data'));
    }

    /** @test */
    public function daftar_rombel_paginasi_dan_validasi_per_page(): void
    {
        $w = $this->world();
        foreach (['VII-B', 'VII-C'] as $name) {
            Rombel::create(['school_id' => $w['school']->id, 'academic_year_id' => $w['year']->id, 'name' => $name, 'grade_level' => 7]);
        }

        $r = $this->rombelList($w, '?per_page=1&page=2');

        $r->assertStatus(200);
        $this->assertSame(['VII-B'], array_column($r->json('data'), 'name'));
        $this->assertSame(['page' => 2, 'per_page' => 1, 'total' => 3, 'total_pages' => 3], $r->json('meta'));

        $this->assertSame([], $this->rombelList($w, '?per_page=1&page=9')->json('data'));
        $this->rombelList($w, '?per_page=101')->assertStatus(422);
        $this->rombelList($w, '?page=0')->assertStatus(422);
    }

    /** @test */
    public function daftar_rombel_sekolah_tidak_ada_404_dan_tahun_sekolah_lain_tidak_membocorkan_rombel(): void
    {
        $w = $this->world();
        $other = $this->fxSchool('SD Lain');
        $otherYear = $this->fxAcademicYear($other);
        $this->fxRombel($other, $otherYear, 'X-A');

        $this->rombelList($w, '', 999999)->assertStatus(404);

        $r = $this->rombelList($w, "?academic_year_id={$otherYear->id}");
        $r->assertStatus(200);
        $this->assertSame([], $r->json('data'), 'tahun ajaran milik sekolah lain tidak membuka rombel sekolah lain');
    }

    /** @test */
    public function matrix_16_tidak_berubah_super_admin_tetap_403_pada_rombels(): void
    {
        $w = $this->world();

        $this->api('GET', '/api/v1/rombels', $w['sa'])->assertStatus(403);
        $this->api('GET', "/api/v1/rombels/{$w['rombel']->id}", $w['sa'])->assertStatus(403);
        $this->api('POST', '/api/v1/rombels', $w['sa'], ['school_id' => $w['school']->id, 'name' => 'X', 'academic_year_id' => $w['year']->id, 'grade_level' => 7])->assertStatus(403);
        $this->api('PATCH', "/api/v1/rombels/{$w['rombel']->id}", $w['sa'], ['name' => 'X'])->assertStatus(403);
        $this->api('DELETE', "/api/v1/rombels/{$w['rombel']->id}", $w['sa'])->assertStatus(403);
    }

    // ---------------------------------------------------------------- bagian 3.6: tidak bisa diubah lewat endpoint lain

    /** @test */
    public function premium_until_bukan_fillable_dan_tidak_masuk_allowlist(): void
    {
        foreach ([\App\Models\Student::class, \App\Models\Rombel::class, \App\Models\School::class] as $model) {
            $this->assertNotContains('premium_until', (new $model)->getFillable(), $model);
            $this->assertFalse((new $model)->isFillable('premium_until'), $model);
        }

        foreach (['Student/UpdateStudentRequest.php', 'School/UpdateSchoolRequest.php'] as $file) {
            $this->assertStringNotContainsString('premium_until', file_get_contents(app_path("Http/Requests/{$file}")), $file);
        }
    }

    /** @test */
    public function patch_siswa_dan_patch_sekolah_menolak_premium_until_422_protected_field(): void
    {
        $w = $this->world();
        $this->setUntil('students', $w['student']->id, '2027-01-31 16:59:59');

        $r = $this->api('PATCH', "/api/v1/students/{$w['student']->id}", $w['teacher'], ['premium_until' => '2099-01-01T00:00:00Z']);
        $r->assertStatus(422);
        $this->assertSame('protected_field', $r->json('error.code'));

        $r = $this->api('PATCH', "/api/v1/schools/{$w['school']->id}", $w['sa'], ['name' => 'SD Baru Nama', 'premium_until' => '2099-01-01T00:00:00Z']);
        $r->assertStatus(422);
        $this->assertSame('protected_field', $r->json('error.code'));

        $this->assertSame('2027-01-31 16:59:59', $this->rawUntil('students', $w['student']->id));
        $this->assertNull($this->rawUntil('schools', $w['school']->id));
        $this->assertSame('SD Premium', School::find($w['school']->id)->name);
    }

    /** @test */
    public function create_dan_update_lain_mengabaikan_premium_until_kepala_sekolah_tidak_bisa_memberi_premium_kelas(): void
    {
        $w = $this->world();
        $extra = '2099-01-01T00:00:00Z';

        // POST /rombels (Headmaster)
        $r = $this->api('POST', '/api/v1/rombels', $w['hm'], [
            'school_id' => $w['school']->id, 'name' => 'VII-Z', 'academic_year_id' => $w['year']->id,
            'grade_level' => 7, 'premium_until' => $extra,
        ]);
        $r->assertStatus(201);
        $this->assertNull($this->rawUntil('rombels', $r->json('data.id')));
        $this->assertArrayNotHasKey('premium_until', $r->json('data'), 'RombelResource tidak memuat premium_until');

        // PATCH /rombels/{id} (Headmaster): field asing diabaikan, field sah tetap berlaku
        $r = $this->api('PATCH', "/api/v1/rombels/{$w['rombel']->id}", $w['hm'], ['name' => 'VII-AA', 'premium_until' => $extra]);
        $r->assertStatus(200);
        $this->assertSame('VII-AA', Rombel::find($w['rombel']->id)->name);
        $this->assertNull($this->rawUntil('rombels', $w['rombel']->id));

        // POST /schools (Super Admin)
        $r = $this->api('POST', '/api/v1/schools', $w['sa'], ['name' => 'SD Baru', 'premium_until' => $extra]);
        $r->assertStatus(201);
        $this->assertNull($this->rawUntil('schools', $r->json('data.id')));

        // POST /students (Teacher, rombel aktifnya)
        $r = $this->api('POST', '/api/v1/students', $w['teacher'], [
            'rombel_id' => $w['rombel']->id, 'name' => 'Murid Baru', 'nisn' => '4001',
            'gender' => 'laki-laki', 'premium_until' => $extra,
        ]);
        $r->assertStatus(201);
        $this->assertNull($this->rawUntil('students', $r->json('data.id')));
        $this->assertArrayNotHasKey('is_premium', $r->json('data'), 'POST /students tidak berubah bentuk');
    }
}
