<?php

namespace Tests\Feature\Premium;

use App\Models\Rombel;
use App\Services\Premium\PremiumResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PREM-001 (addendum FEAT-Premium bagian 2 dan 6): field premium pada respons. Selalu di AKHIR objek data;
// bentuk endpoint lain tidak berubah. Penyamaran `poin` untuk Student non-premium: PremiumGatingTest (FEAT-PREM-002).
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP; jalankan php artisan test lalu laporkan hasilnya.

class PremiumFieldsTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
    }

    private function lastKeys(array $data, int $n): array
    {
        return array_slice(array_keys($data), -$n);
    }

    // ---------------------------------------------------------------- /auth/me dan /dashboard/student

    /** @test */
    public function auth_me_student_memuat_field_premium_di_akhir_dan_status_dihitung_dari_database(): void
    {
        $w = $this->world();

        $r = $this->api('GET', '/api/v1/auth/me', $w['studentUser']);
        $r->assertStatus(200);
        $this->assertSame(['rombel', 'photo', 'is_premium', 'premium_until'], $this->lastKeys($r->json('data'), 4));
        $this->assertFalse($r->json('data.is_premium'));
        $this->assertNull($r->json('data.premium_until'));

        // Tiap tingkat membuat premium; efektif = nilai tingkat itu.
        $until = $this->t()->addDays(10);
        foreach ([['students', $w['student']->id], ['rombels', $w['rombel']->id], ['schools', $w['school']->id]] as [$table, $id]) {
            $this->setUntil($table, $id, $until);

            $r = $this->api('GET', '/api/v1/auth/me', $w['studentUser']);
            $this->assertTrue($r->json('data.is_premium'), "tingkat {$table}");
            $this->assertSame(PremiumResolver::iso($until), $r->json('data.premium_until'), "tingkat {$table}");

            $this->setUntil($table, $id, null);
        }

        // Kedaluwarsa = tidak premium.
        $this->setUntil('students', $w['student']->id, $this->t()->subSecond());
        $r = $this->api('GET', '/api/v1/auth/me', $w['studentUser']);
        $this->assertFalse($r->json('data.is_premium'));
        $this->assertNull($r->json('data.premium_until'));
    }

    /** @test */
    public function auth_me_role_lain_tidak_berubah(): void
    {
        $w = $this->world();
        $this->setUntil('schools', $w['school']->id, $this->t()->addDays(10));

        foreach (['sa', 'hm', 'teacher'] as $role) {
            $data = $this->api('GET', '/api/v1/auth/me', $w[$role])->json('data');
            $this->assertArrayNotHasKey('is_premium', $data, $role);
            $this->assertArrayNotHasKey('premium_until', $data, $role);
        }
    }

    /** @test */
    public function dashboard_student_memuat_field_premium_di_akhir_dan_field_lama_tetap(): void
    {
        $w = $this->world();
        $until = $this->t()->addDays(5);
        $this->setUntil('rombels', $w['rombel']->id, $until);

        $r = $this->api('GET', '/api/v1/dashboard/student', $w['studentUser']);
        $r->assertStatus(200);

        $data = $r->json('data');
        $this->assertSame(['rombel', 'photo', 'is_premium', 'premium_until'], $this->lastKeys($data, 4));
        $this->assertTrue($data['is_premium']);
        $this->assertSame(PremiumResolver::iso($until), $data['premium_until']);
        $this->assertArrayHasKey('poin', $data);
        $this->assertArrayHasKey('gamification_level', $data);
        $this->assertSame(0, $data['poin'], 'siswa premium (tingkat kelas): poin tampil');
    }

    // ---------------------------------------------------------------- GET /students (daftar) dan GET /students/{id}

    /** @test */
    public function daftar_siswa_memuat_field_premium_di_akhir_untuk_semua_role(): void
    {
        $w = $this->world();
        $until = $this->t()->addDays(10);
        $this->setUntil('schools', $w['school']->id, $until);

        foreach (['sa', 'hm', 'teacher', 'studentUser'] as $role) {
            $r = $this->api('GET', '/api/v1/students', $w[$role]);
            $r->assertStatus(200);

            $row = $r->json('data.0');
            $this->assertSame($w['student']->id, $row['id'], $role);
            $this->assertTrue($row['is_premium'], $role);
            $this->assertSame(PremiumResolver::iso($until), $row['premium_until'], $role);
            // FEAT-ADMIN-004: pada DAFTAR, Super Admin kini juga menerima premium_sources dan rombel (paling akhir);
            // role lain tetap tidak.
            if ($role === 'sa') {
                $this->assertSame(['is_premium', 'premium_until', 'premium_sources', 'rombel'], $this->lastKeys($row, 4), $role);
            } else {
                $this->assertArrayNotHasKey('premium_sources', $row, "{$role}: sources hanya untuk Super Admin");
                $this->assertSame(['is_premium', 'premium_until'], $this->lastKeys($row, 2), $role);
            }
        }

        // Teacher: qr_regenerated_at tetap ADA dan field premium SESUDAHNYA.
        $row = $this->api('GET', '/api/v1/students', $w['teacher'])->json('data.0');
        $this->assertSame(['qr_regenerated_at', 'is_premium', 'premium_until'], $this->lastKeys($row, 3));
    }

    /** @test */
    public function daftar_siswa_non_premium_is_premium_false_dan_premium_until_null(): void
    {
        $w = $this->world();

        $row = $this->api('GET', '/api/v1/students', $w['sa'])->json('data.0');

        $this->assertFalse($row['is_premium']);
        $this->assertNull($row['premium_until']);
    }

    /** @test */
    public function detail_siswa_super_admin_memuat_premium_sources_mentah_termasuk_yang_lewat(): void
    {
        $w = $this->world();
        $expired = $this->t()->subDays(2);
        $rombelUntil = $this->t()->addDays(7);
        $this->setUntil('students', $w['student']->id, $expired);
        $this->setUntil('rombels', $w['rombel']->id, $rombelUntil);

        $r = $this->api('GET', "/api/v1/students/{$w['student']->id}", $w['sa']);
        $r->assertStatus(200);

        $data = $r->json('data');
        $this->assertSame(['is_premium', 'premium_until', 'premium_sources'], $this->lastKeys($data, 3));
        $this->assertTrue($data['is_premium']);
        $this->assertSame(PremiumResolver::iso($rombelUntil), $data['premium_until'], 'efektif = yang aktif terbesar');
        $this->assertSame([
            'student' => PremiumResolver::iso($expired),
            'rombel'  => PremiumResolver::iso($rombelUntil),
            'school'  => null,
        ], $data['premium_sources']);
    }

    /** @test */
    public function detail_siswa_role_lain_tanpa_premium_sources_tetapi_dengan_is_premium(): void
    {
        $w = $this->world();
        $this->setUntil('schools', $w['school']->id, $this->t()->addDays(10));

        foreach (['hm', 'teacher', 'studentUser'] as $role) {
            $r = $this->api('GET', "/api/v1/students/{$w['student']->id}", $w[$role]);
            $r->assertStatus(200);

            $data = $r->json('data');
            $this->assertArrayNotHasKey('premium_sources', $data, $role);
            $this->assertTrue($data['is_premium'], $role);
            $this->assertSame(['is_premium', 'premium_until'], $this->lastKeys($data, 2), $role);
            $this->assertArrayNotHasKey('qr_regenerated_at', $data, "{$role}: detail tidak memuat qr_regenerated_at (INTEG-QR-001)");
        }
    }

    /** @test */
    public function patch_siswa_tidak_berubah_bentuk(): void
    {
        $w = $this->world();

        $r = $this->api('PATCH', "/api/v1/students/{$w['student']->id}", $w['teacher'], ['name' => 'Nama Baru']);

        $r->assertStatus(200);
        $this->assertArrayNotHasKey('is_premium', $r->json('data'));
        $this->assertArrayNotHasKey('premium_until', $r->json('data'));
    }

    /** @test */
    public function jumlah_query_get_students_tetap_saat_jumlah_siswa_naik(): void
    {
        $w = $this->world();
        $this->extraStudent($w['school'], '3101', $w['rombel']);
        $this->setUntil('schools', $w['school']->id, $this->t()->addDays(10));

        $count = function () use ($w): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->api('GET', '/api/v1/students?per_page=100', $w['sa'])->assertStatus(200);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $withTwo = $count();

        foreach (['3102', '3103', '3104', '3105', '3106', '3107'] as $nisn) {
            $this->extraStudent($w['school'], $nisn, $w['rombel']);
        }

        $this->assertSame($withTwo, $count(), 'jumlah query harus sama untuk 2 dan 8 siswa');
    }

    // ---------------------------------------------------------------- sekolah dan rombel

    /** @test */
    public function sekolah_memuat_premium_mentah_di_akhir_pada_get_dan_patch_super_admin(): void
    {
        $w = $this->world();
        $id = $w['school']->id;

        $list = $this->api('GET', '/api/v1/schools', $w['sa'])->json('data.0');
        $this->assertSame('premium_until', array_key_last($list));
        $this->assertNull($list['premium_until']);

        $until = $this->t()->addDays(10);
        $this->setUntil('schools', $id, $until);

        $show = $this->api('GET', "/api/v1/schools/{$id}", $w['sa'])->json('data');
        $this->assertSame('premium_until', array_key_last($show));
        $this->assertSame(PremiumResolver::iso($until), $show['premium_until']);

        $patch = $this->api('PATCH', "/api/v1/schools/{$id}", $w['sa'], ['name' => 'SD Premium Baru']);
        $patch->assertStatus(200);
        $this->assertSame('premium_until', array_key_last($patch->json('data')));
        $this->assertSame(PremiumResolver::iso($until), $patch->json('data.premium_until'));

        // Nilai yang sudah lewat tetap tampil mentah pada tingkat sekolah.
        $past = $this->t()->subDays(3);
        $this->setUntil('schools', $id, $past);
        $this->assertSame(PremiumResolver::iso($past), $this->api('GET', "/api/v1/schools/{$id}", $w['sa'])->json('data.premium_until'));
    }

    /** @test */
    public function rombel_untuk_headmaster_dan_teacher_tidak_memuat_premium_until(): void
    {
        $w = $this->world();
        $this->setUntil('rombels', $w['rombel']->id, $this->t()->addDays(10));

        foreach (['hm', 'teacher'] as $role) {
            $list = $this->api('GET', '/api/v1/rombels', $w[$role]);
            $list->assertStatus(200);
            $this->assertArrayNotHasKey('premium_until', $list->json('data.0'), $role);

            $show = $this->api('GET', "/api/v1/rombels/{$w['rombel']->id}", $w[$role]);
            $show->assertStatus(200);
            $this->assertArrayNotHasKey('premium_until', $show->json('data'), $role);
        }
    }
}
