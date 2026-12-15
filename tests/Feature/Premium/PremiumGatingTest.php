<?php

namespace Tests\Feature\Premium;

use App\Models\Habit;
use App\Models\Indicator;
use App\Models\Student;
use App\Services\Gamification\LevelService;
use Database\Seeders\GamificationLevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PREM-002 (DF-10..DF-15; addendum FEAT-Premium bagian 4 dan 6; Matrix #75, #76, #77): penegakan batas premium
// pada fitur siswa. Waktu dibekukan (PremiumTestHelpers).
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP; jalankan php artisan test lalu laporkan hasilnya.

class PremiumGatingTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers;

    private const FUTURE = '2027-01-31 16:59:59';

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->seed(GamificationLevelSeeder::class);
    }

    /**
     * Kelas campuran. Rombel VII-A (A, B, C) dan VII-B (D, E), grade sama dan tahun ajaran aktif yang sama.
     * Premium (tingkat siswa): A, B, D. Non-premium: C, E. Poin: A 50, B 80, C 100, D 90, E 200.
     *
     * @return array<string, mixed>
     */
    private function mixed(): array
    {
        $w = $this->world();
        $rombel2 = $this->fxRombel($w['school'], $w['year'], 'VII-B');

        $a = $w['student'];
        $b = $this->extraStudent($w['school'], '3002', $w['rombel']);
        $c = $this->extraStudent($w['school'], '3003', $w['rombel']);
        $d = $this->extraStudent($w['school'], '3004', $rombel2);
        $e = $this->extraStudent($w['school'], '3005', $rombel2);

        foreach ([[$a, 50], [$b, 80], [$c, 100], [$d, 90], [$e, 200]] as [$s, $poin]) {
            Student::whereKey($s->id)->update(['poin' => $poin]);
        }

        foreach ([$a, $b, $d] as $s) {
            $this->setUntil('students', $s->id, self::FUTURE);
        }

        return $w + ['rombel2' => $rombel2, 'a' => $a, 'b' => $b, 'c' => $c, 'd' => $d, 'e' => $e];
    }

    private function names($response): array
    {
        return array_column($response->json('data'), 'name');
    }

    // ---------------------------------------------------------------- GET /gamification/me

    /** @test */
    public function gamification_me_student_premium_dari_tiap_tingkat_200(): void
    {
        $w = $this->world();
        Student::whereKey($w['student']->id)->update(['poin' => 100]);

        foreach ([['students', $w['student']->id], ['rombels', $w['rombel']->id], ['schools', $w['school']->id]] as [$table, $id]) {
            $this->setUntil($table, $id, self::FUTURE);

            $r = $this->api('GET', '/api/v1/gamification/me', $w['studentUser']);
            $r->assertStatus(200);
            $this->assertSame(100, $r->json('data.poin'), "tingkat {$table}");
            $this->assertSame(app(LevelService::class)->levelForPoin(100), $r->json('data.gamification_level'), "tingkat {$table}");

            $this->setUntil($table, $id, null);
        }
    }

    /** @test */
    public function gamification_me_student_non_premium_403_premium_required_dengan_bentuk_baku(): void
    {
        $w = $this->world();

        $r = $this->api('GET', '/api/v1/gamification/me', $w['studentUser']);

        $r->assertStatus(403);
        $this->assertSame('premium_required', $r->json('error.code'));
        $this->assertSame('Fitur ini hanya untuk siswa premium.', $r->json('error.message'));
        $this->assertSame([], $r->json('error.details'));
    }

    /** @test */
    public function gamification_me_role_lain_tetap_403_forbidden_bukan_premium_required(): void
    {
        $w = $this->world();

        foreach (['sa', 'hm', 'teacher'] as $role) {
            $r = $this->api('GET', '/api/v1/gamification/me', $w[$role]);
            $r->assertStatus(403);
            $this->assertSame('forbidden', $r->json('error.code'), $role);
        }

        $this->api('GET', '/api/v1/gamification/me', null)->assertStatus(401);
    }

    /** @test */
    public function perubahan_premium_berlaku_pada_request_berikutnya_dengan_token_yang_sama(): void
    {
        $w = $this->world();
        $headers = ['Authorization' => 'Bearer ' . $this->fxToken($w['studentUser'])];

        $this->getJson('/api/v1/gamification/me', $headers)->assertStatus(403);

        $this->setUntil('students', $w['student']->id, $this->t()->addDays(10));
        $this->getJson('/api/v1/gamification/me', $headers)->assertStatus(200);

        // Masa habis berlaku seketika, tanpa penjadwal: nilai di masa lalu = terkunci lagi, token sama.
        $this->setUntil('students', $w['student']->id, $this->t()->subSecond());
        $r = $this->getJson('/api/v1/gamification/me', $headers);
        $r->assertStatus(403);
        $this->assertSame('premium_required', $r->json('error.code'));
    }

    // ---------------------------------------------------------------- GET /rankings/*

    /** @test */
    public function rankings_student_non_premium_403_premium_required_sebelum_validasi_lain(): void
    {
        $w = $this->world(); // semua non-premium

        foreach (['rombel', 'angkatan'] as $kind) {
            foreach (['', '?academic_year_id=999999', "?rombel_id=999999&academic_year_id={$w['year']->id}", '?per_page=101'] as $query) {
                $r = $this->api('GET', "/api/v1/rankings/{$kind}{$query}", $w['studentUser']);
                $r->assertStatus(403);
                $this->assertSame('premium_required', $r->json('error.code'), "{$kind}{$query}");
            }
        }
    }

    /** @test */
    public function ranking_rombel_student_premium_hanya_memuat_siswa_premium(): void
    {
        $m = $this->mixed();

        $r = $this->api('GET', '/api/v1/rankings/rombel', $m['studentUser']); // A
        $r->assertStatus(200);

        $this->assertSame(['Siswa 3002', 'Siswa 3001'], $this->names($r), 'B (80) lalu A (50); C (100, non-premium) tidak tampil');
        $this->assertSame(['page' => 1, 'per_page' => 20, 'total' => 2, 'total_pages' => 1], $r->json('meta'));
        $this->assertStringNotContainsString('Siswa 3003', $r->getContent(), 'nama siswa non-premium tidak pernah tampil');
        $this->assertContains($m['a']->id, array_column($r->json('data'), 'student_id'), 'pemanggil premium selalu ikut tampil');
        $this->assertSame(['student_id', 'name', 'rombel', 'poin', 'level'], array_keys($r->json('data.0')), 'bentuk baris tidak berubah');
    }

    /** @test */
    public function ranking_angkatan_student_premium_hanya_memuat_siswa_premium_lintas_rombel(): void
    {
        $m = $this->mixed();

        $r = $this->api('GET', '/api/v1/rankings/angkatan', $m['studentUser']); // A
        $r->assertStatus(200);

        $this->assertSame(['Siswa 3004', 'Siswa 3002', 'Siswa 3001'], $this->names($r), 'D (90), B (80), A (50); C dan E non-premium tidak tampil');
        $this->assertSame(3, $r->json('meta.total'));
        $this->assertStringNotContainsString('Siswa 3003', $r->getContent());
        $this->assertStringNotContainsString('Siswa 3005', $r->getContent());
    }

    /** @test */
    public function ranking_teacher_tetap_memuat_seluruh_siswa(): void
    {
        $m = $this->mixed();

        $rombel = $this->api('GET', '/api/v1/rankings/rombel', $m['teacher']);
        $rombel->assertStatus(200);
        $this->assertSame(['Siswa 3003', 'Siswa 3002', 'Siswa 3001'], $this->names($rombel));
        $this->assertSame(3, $rombel->json('meta.total'), 'meta.total Teacher berbeda dari Student untuk rombel yang sama');

        $angkatan = $this->api('GET', '/api/v1/rankings/angkatan', $m['teacher']);
        $angkatan->assertStatus(200);
        $this->assertSame(['Siswa 3005', 'Siswa 3003', 'Siswa 3004', 'Siswa 3002', 'Siswa 3001'], $this->names($angkatan));
        $this->assertSame(5, $angkatan->json('meta.total'));
    }

    /** @test */
    public function ranking_hanya_headmaster_dan_super_admin_tetap_403_forbidden(): void
    {
        $w = $this->world();

        foreach (['rombel', 'angkatan'] as $kind) {
            foreach (['hm', 'sa'] as $role) {
                $r = $this->api('GET', "/api/v1/rankings/{$kind}", $w[$role]);
                $r->assertStatus(403);
                $this->assertSame('forbidden', $r->json('error.code'), "{$kind} {$role}");
            }
        }
    }

    /** @test */
    public function ranking_premium_sendirian_tetap_satu_baris_dan_premium_tingkat_kelas_dan_sekolah_membuka_semua(): void
    {
        $m = $this->mixed();

        // Hanya A yang premium: satu baris (dirinya).
        $this->setUntil('students', $m['b']->id, null);
        $this->setUntil('students', $m['d']->id, null);

        $r = $this->api('GET', '/api/v1/rankings/rombel', $m['studentUser']);
        $this->assertSame(['Siswa 3001'], $this->names($r));
        $this->assertSame(1, $r->json('meta.total'));
        $r = $this->api('GET', '/api/v1/rankings/angkatan', $m['studentUser']);
        $this->assertSame(['Siswa 3001'], $this->names($r));

        // Premium tingkat kelas VII-A: seluruh VII-A premium; VII-B tetap non-premium (D, E).
        $this->setUntil('rombels', $m['rombel']->id, self::FUTURE);
        $r = $this->api('GET', '/api/v1/rankings/angkatan', $m['studentUser']);
        $this->assertSame(['Siswa 3003', 'Siswa 3002', 'Siswa 3001'], $this->names($r));

        // Premium tingkat sekolah: semua siswa sekolah itu premium.
        $this->setUntil('schools', $m['school']->id, self::FUTURE);
        $r = $this->api('GET', '/api/v1/rankings/angkatan', $m['studentUser']);
        $this->assertSame(5, $r->json('meta.total'));
    }

    /** @test */
    public function ranking_student_premium_paginasi_mengikuti_baris_yang_tampil(): void
    {
        $m = $this->mixed();

        $page2 = $this->api('GET', '/api/v1/rankings/angkatan?per_page=2&page=2', $m['studentUser']);

        $page2->assertStatus(200);
        $this->assertSame(['Siswa 3001'], $this->names($page2));
        $this->assertSame(['page' => 2, 'per_page' => 2, 'total' => 3, 'total_pages' => 2], $page2->json('meta'));
    }

    // ---------------------------------------------------------------- dashboard dan data siswa

    /** @test */
    public function dashboard_student_non_premium_poin_dan_level_null_field_lain_sama(): void
    {
        $w = $this->world();
        Student::whereKey($w['student']->id)->update(['poin' => 120]);

        $non = $this->api('GET', '/api/v1/dashboard/student', $w['studentUser'])->json('data');

        $this->setUntil('students', $w['student']->id, self::FUTURE);
        $prem = $this->api('GET', '/api/v1/dashboard/student', $w['studentUser'])->json('data');

        $this->assertSame(array_keys($prem), array_keys($non), 'key tetap ada dan urutannya sama');
        $this->assertArrayHasKey('poin', $non);
        $this->assertNull($non['poin']);
        $this->assertNull($non['gamification_level']);
        $this->assertFalse($non['is_premium']);

        foreach (['wali_kelas', 'habit_summary_today', 'rombel', 'photo'] as $key) {
            $this->assertSame($prem[$key], $non[$key], $key);
        }

        $this->assertSame(120, $prem['poin']);
        $this->assertSame(app(LevelService::class)->levelForPoin(120), $prem['gamification_level']);
        $this->assertTrue($prem['is_premium']);
    }

    /** @test */
    public function get_students_list_dan_detail_poin_null_hanya_untuk_pemanggil_student_non_premium(): void
    {
        $w = $this->world();
        Student::whereKey($w['student']->id)->update(['poin' => 120]);
        $id = $w['student']->id;

        // Student non-premium: key `poin` ada, nilainya null, di daftar maupun detail sendiri.
        $list = $this->api('GET', '/api/v1/students', $w['studentUser'])->json('data.0');
        $this->assertArrayHasKey('poin', $list);
        $this->assertNull($list['poin']);

        $detail = $this->api('GET', "/api/v1/students/{$id}", $w['studentUser'])->json('data');
        $this->assertArrayHasKey('poin', $detail);
        $this->assertNull($detail['poin']);

        // SA, HM, Teacher: poin tampil walau siswanya non-premium (penentuan memakai role pemanggil).
        foreach (['sa', 'hm', 'teacher'] as $role) {
            $this->assertSame(120, $this->api('GET', '/api/v1/students', $w[$role])->json('data.0.poin'), "daftar {$role}");
            $this->assertSame(120, $this->api('GET', "/api/v1/students/{$id}", $w[$role])->json('data.poin'), "detail {$role}");
        }

        // Student premium: poin tampil.
        $this->setUntil('students', $id, self::FUTURE);
        $this->assertSame(120, $this->api('GET', '/api/v1/students', $w['studentUser'])->json('data.0.poin'));
        $this->assertSame(120, $this->api('GET', "/api/v1/students/{$id}", $w['studentUser'])->json('data.poin'));
    }

    /** @test */
    public function post_dan_patch_siswa_oleh_teacher_tidak_menyamarkan_poin(): void
    {
        $w = $this->world();
        Student::whereKey($w['student']->id)->update(['poin' => 120]);

        $patch = $this->api('PATCH', "/api/v1/students/{$w['student']->id}", $w['teacher'], ['name' => 'Nama Baru']);
        $patch->assertStatus(200);
        $this->assertSame(120, $patch->json('data.poin'), 'siswa non-premium, pemanggil Teacher');

        $post = $this->api('POST', '/api/v1/students', $w['teacher'], [
            'rombel_id' => $w['rombel']->id, 'name' => 'Murid Baru', 'nisn' => '4001', 'gender' => 'laki-laki',
        ]);
        $post->assertStatus(201);
        $this->assertSame(0, $post->json('data.poin'));
    }

    /** @test */
    public function students_id_gamification_tetap_untuk_sa_hm_teacher_tanpa_melihat_status_premium(): void
    {
        $w = $this->world();
        Student::whereKey($w['student']->id)->update(['poin' => 400]);

        foreach (['sa', 'hm', 'teacher'] as $role) {
            $r = $this->api('GET', "/api/v1/students/{$w['student']->id}/gamification", $w[$role]);
            $r->assertStatus(200);
            $this->assertSame(400, $r->json('data.poin'), $role);
        }
    }

    // ---------------------------------------------------------------- alur isi kebiasaan tetap penuh (DF-10, DF-11, DF-12)

    /** @test */
    public function isi_kebiasaan_riwayat_dan_panduan_tetap_berfungsi_dan_poin_tetap_dihitung_untuk_non_premium(): void
    {
        $w = $this->world(); // non-premium
        $user = $w['studentUser'];

        $habit = Habit::create(['code' => 'ibadah', 'name' => 'Ibadah', 'allows_multi_select' => false, 'sort_order' => 1]);
        $indicator = Indicator::create(['habit_id' => $habit->id, 'name' => 'Sholat 5 waktu', 'point' => 25, 'is_exclusive' => false, 'sort_order' => 1]);

        $bermasyarakat = Habit::create(['code' => 'bermasyarakat', 'name' => 'Bermasyarakat', 'allows_multi_select' => true, 'sort_order' => 7]);
        $i1 = Indicator::create(['habit_id' => $bermasyarakat->id, 'name' => 'Gotong royong', 'point' => null, 'is_exclusive' => false, 'sort_order' => 1]);
        $i2 = Indicator::create(['habit_id' => $bermasyarakat->id, 'name' => 'Menolong', 'point' => null, 'is_exclusive' => false, 'sort_order' => 2]);

        // POST habit biasa: 25 + 10 (mandiri) = 35; poin_awarded TETAP tampil untuk non-premium.
        $post = $this->api('POST', "/api/v1/habits/{$habit->id}/entries", $user, ['indicator_id' => $indicator->id, 'initiative' => 'mandiri']);
        $post->assertStatus(201);
        $this->assertSame(35, $post->json('data.poin_awarded'));

        // POST Bermasyarakat: dua indikator positif = 25 + 10 (mandiri) = 35.
        $berm = $this->api('POST', '/api/v1/bermasyarakat/entries', $user, ['indicator_ids' => [$i1->id, $i2->id], 'initiative' => 'mandiri']);
        $berm->assertStatus(201);
        $this->assertSame(35, $berm->json('data.poin_awarded'));

        // students.poin TETAP bertambah di database (DF-12), walau tampilan total dikunci.
        $this->assertSame(70, (int) Student::find($w['student']->id)->poin);

        // Riwayat, daftar habit, dan panduan tetap 200; poin_awarded per entri tetap ada.
        $entries = $this->api('GET', '/api/v1/habits/entries', $user);
        $entries->assertStatus(200);
        $this->assertSame(35, $entries->json('data.0.poin_awarded'));

        $bermEntries = $this->api('GET', '/api/v1/bermasyarakat/entries', $user);
        $bermEntries->assertStatus(200);
        $this->assertSame(35, $bermEntries->json('data.0.poin_awarded'));

        $this->api('GET', '/api/v1/habits', $user)->assertStatus(200);
        $this->api('GET', "/api/v1/rombels/{$w['rombel']->id}/habit-guides", $user)->assertStatus(200);

        // Total, level, dan ranking terkunci; setelah premium, total yang sudah terkumpul tampil.
        $this->api('GET', '/api/v1/gamification/me', $user)->assertStatus(403);

        $this->setUntil('students', $w['student']->id, self::FUTURE);
        $me = $this->api('GET', '/api/v1/gamification/me', $user);
        $me->assertStatus(200);
        $this->assertSame(70, $me->json('data.poin'));
    }
}
