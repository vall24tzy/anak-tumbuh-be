<?php

namespace Tests\Feature\Auth;

use App\Http\Resources\User\MeResource;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesSchoolFixtures;
use Tests\TestCase;

// FEAT-SCHOOL-002 (API Contract v1.3 addendum FEAT-Auth-Me-School, DRAF; pilihan A1 Pemilik).
// `school` pada GET /auth/me untuk Headmaster dan Teacher memuat tepat empat kunci:
// id, name, kecamatan, kabupaten. Student dan Super Admin tidak berubah.
// File ini baru (tidak mengubah AuthMeTest dan MeStudentRombelPhotoTest) agar tidak bentrok
// dengan perubahan FEAT-PREM-001 pada MeStudentRombelPhotoTest.
//
// STATUS EKSEKUSI: lihat docs/team-log/FEAT-SCHOOL-002.md.

class MeStaffSchoolRegionTest extends TestCase
{
    use RefreshDatabase, CreatesSchoolFixtures;

    private const KUNCI_STAF = ['id', 'name', 'kecamatan', 'kabupaten'];

    private function schoolTerisi(string $name = 'SD Satu'): School
    {
        return School::create([
            'name' => $name, 'address' => 'Jl. Rahasia 1',
            'kecamatan' => 'Coblong', 'kabupaten' => 'Kota Bandung',
        ]);
    }

    protected function apiPatch(string $uri, ?string $token = null, array $body = [])
    {
        return $this->patchJson($uri, $body, $token ? ['Authorization' => "Bearer {$token}"] : []);
    }

    /** @test */
    public function headmaster_dan_teacher_school_memuat_tepat_empat_kunci_berurutan_dengan_nilai(): void
    {
        $school = $this->schoolTerisi();
        $hm = $this->fxHeadmaster($school, '1001');
        $teacher = $this->fxTeacher($school, '2001');

        foreach ([$hm, $teacher] as $user) {
            $res = $this->apiGet('/api/v1/auth/me', $this->fxToken($user))->assertStatus(200);

            $this->assertSame(self::KUNCI_STAF, array_keys($res->json('data.school')));
            $res->assertJsonPath('data.school', [
                'id' => $school->id, 'name' => 'SD Satu',
                'kecamatan' => 'Coblong', 'kabupaten' => 'Kota Bandung',
            ]);
            // Kunci tingkat atas (F-25) tidak berubah.
            $this->assertSame(['id', 'role', 'name', 'nip', 'school'], array_keys($res->json('data')));
        }
    }

    /** @test */
    public function sekolah_lama_belum_diisi_kunci_wilayah_ada_bernilai_null(): void
    {
        $school = $this->fxSchool('SD Lama'); // tanpa kecamatan dan kabupaten
        $hm = $this->fxHeadmaster($school, '1001');
        $teacher = $this->fxTeacher($school, '2001');

        foreach ([$hm, $teacher] as $user) {
            $res = $this->apiGet('/api/v1/auth/me', $this->fxToken($user))->assertStatus(200);

            $this->assertSame(self::KUNCI_STAF, array_keys($res->json('data.school')));
            $this->assertArrayHasKey('kecamatan', $res->json('data.school'));
            $this->assertArrayHasKey('kabupaten', $res->json('data.school'));
            $res->assertJsonPath('data.school.kecamatan', null)
                ->assertJsonPath('data.school.kabupaten', null);
        }
    }

    /** @test */
    public function student_school_tetap_hanya_id_dan_name(): void
    {
        $school = $this->schoolTerisi();
        $student = $this->fxStudent($school, '0051110001');

        $res = $this->apiGet('/api/v1/auth/me', $this->fxToken($student))->assertStatus(200);

        $this->assertSame(['id', 'name'], array_keys($res->json('data.school')));
        $res->assertJsonPath('data.school', ['id' => $school->id, 'name' => 'SD Satu'])
            ->assertJsonMissingPath('data.school.kecamatan')
            ->assertJsonMissingPath('data.school.kabupaten');
    }

    /** @test */
    public function super_admin_tanpa_school_dan_staf_tanpa_profil_school_null(): void
    {
        $sa = $this->fxSuperAdmin('sa_me_region');
        $res = $this->apiGet('/api/v1/auth/me', $this->fxToken($sa))->assertStatus(200);
        $this->assertSame(['id', 'role', 'name'], array_keys($res->json('data')));

        // Staf tanpa profil/sekolah tidak bisa mencapai /auth/me lewat HTTP (gerbang jwt memberi 403),
        // jadi cabang null diuji langsung pada resource.
        foreach (['headmaster', 'teacher'] as $i => $role) {
            $user = User::create(['role' => $role, 'username' => "tanpa_profil_{$i}", 'password' => 'secret']);
            $data = (new MeResource($user))->toArray(Request::create('/'));

            $this->assertArrayHasKey('school', $data);
            $this->assertNull($data['school']);
        }
    }

    /** @test */
    public function nilai_baru_terlihat_setelah_patch_sekolah_dengan_token_yang_sama(): void
    {
        $school = $this->fxSchool('SD Lama');
        $hm = $this->fxHeadmaster($school, '1001');
        $teacher = $this->fxTeacher($school, '2001');
        $sa = $this->fxSuperAdmin('sa_patch_me');

        $tokenHm = $this->fxToken($hm);
        $tokenTeacher = $this->fxToken($teacher);

        $this->apiGet('/api/v1/auth/me', $tokenHm)->assertJsonPath('data.school.kecamatan', null);

        $this->apiPatch("/api/v1/schools/{$school->id}", $this->fxToken($sa), [
            'kecamatan' => 'Cileunyi', 'kabupaten' => 'Kabupaten Bandung',
        ])->assertStatus(200);

        foreach ([$tokenHm, $tokenTeacher] as $token) {
            $this->apiGet('/api/v1/auth/me', $token)->assertStatus(200)
                ->assertJsonPath('data.school.kecamatan', 'Cileunyi')
                ->assertJsonPath('data.school.kabupaten', 'Kabupaten Bandung');
        }

        // Menghapus nilai (null) juga langsung terlihat.
        $this->apiPatch("/api/v1/schools/{$school->id}", $this->fxToken($sa), ['kecamatan' => null])
            ->assertStatus(200);
        $this->apiGet('/api/v1/auth/me', $tokenHm)
            ->assertJsonPath('data.school.kecamatan', null)
            ->assertJsonPath('data.school.kabupaten', 'Kabupaten Bandung');
    }

    /** @test */
    public function premium_until_address_dan_field_sekolah_lain_tidak_muncul(): void
    {
        $school = $this->schoolTerisi();
        // Bila kolom premium_until sudah ada (setelah FEAT-PREM-001 ter-merge), isi supaya test bermakna.
        if (Schema::hasColumn('schools', 'premium_until')) {
            DB::table('schools')->where('id', $school->id)->update(['premium_until' => now()->addYear()]);
        }
        $hm = $this->fxHeadmaster($school, '1001');
        $teacher = $this->fxTeacher($school, '2001');

        foreach ([$hm, $teacher] as $user) {
            $res = $this->apiGet('/api/v1/auth/me', $this->fxToken($user))->assertStatus(200);

            $this->assertSame(self::KUNCI_STAF, array_keys($res->json('data.school')));
            $res->assertJsonMissingPath('data.school.premium_until')
                ->assertJsonMissingPath('data.school.address')
                ->assertJsonMissingPath('data.school.logo');
        }
    }

    /** @test */
    public function jumlah_query_auth_me_staf_tidak_bertambah_dan_schools_dibaca_sekali(): void
    {
        $terisi = $this->schoolTerisi('SD Terisi');
        $kosong = $this->fxSchool('SD Kosong');
        $hmTerisi = $this->fxHeadmaster($terisi, '1001');
        $hmKosong = $this->fxHeadmaster($kosong, '1002');
        $teacher = $this->fxTeacher($terisi, '2001');

        $ukur = function (User $user): array {
            $token = $this->fxToken($user); // login di luar pengukuran
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->apiGet('/api/v1/auth/me', $token)->assertStatus(200);
            $log = DB::getQueryLog();
            DB::disableQueryLog();

            $schools = count(array_filter($log, fn ($q) => preg_match('/from\s+"?schools"?(\s|$)/i', $q['query']) === 1));

            return [count($log), $schools];
        };

        [$nTerisi, $sTerisi] = $ukur($hmTerisi);
        [$nKosong, $sKosong] = $ukur($hmKosong);
        [, $sTeacher] = $ukur($teacher);

        // Mengisi kecamatan/kabupaten tidak menambah query; relasi school dibaca satu kali per request.
        $this->assertSame($nKosong, $nTerisi, 'jumlah query harus sama untuk sekolah terisi dan kosong');
        $this->assertSame(1, $sTerisi, 'schools dibaca tepat satu kali (HM)');
        $this->assertSame(1, $sKosong);
        $this->assertSame(1, $sTeacher, 'schools dibaca tepat satu kali (Teacher)');
    }
}
