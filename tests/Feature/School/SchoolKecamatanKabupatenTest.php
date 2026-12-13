<?php

namespace Tests\Feature\School;

use App\Models\AuditLog;
use App\Models\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSchoolFixtures;
use Tests\TestCase;

// FEAT-SCHOOL-001 (BAGIAN NON-AUDIT) - kolom `kecamatan` dan `kabupaten` pada sekolah.
// SoT: SoT-Amendment-FEAT DF-06 dan bagian 7; Matrix v5.4 DRAF #65 dan #71; addendum FEAT-QR-Cards-School bagian 2
// dan 3; errata DB FEAT bagian 1 (kedua kolom MASUK School::$fillable, FINAL; hanya `premium_until` di luar).
//
// Yang dikunci:
//   - skema: dua kolom varchar(100) NULL; `premium_until` BUKAN bagian migration ini; $fillable
//   - POST /schools: dengan dan tanpa kedua field; nilai BENAR-BENAR tersimpan di database; "" -> null;
//     101 karakter -> 422; POST tidak menulis baris audit_logs sama sekali
//   - PATCH /schools/{id}: hanya name, hanya kecamatan, hanya kabupaten, kombinasi; {kecamatan:null},
//     {kabupaten:null}, "" menghapus nilai (200, bukan 422, jadi bukan required_without); tanpa ketiganya 422;
//     name null/"" tetap 422 walau kecamatan valid ikut dikirim; field lain (address, logo, logo_path,
//     premium_until, ...) 422 protected_field dan tidak ada yang berubah
//   - role: Headmaster/Teacher/Student 403, tanpa token 401, id tidak ada 404
//   - sekolah lama (kedua kolom null) tetap berfungsi; urutan field SchoolResource: ..., kecamatan, kabupaten
//     (TANPA premium_until, milik FEAT-PREM-001)
//
// TERTUNDA (menunggu FEAT-AUDIT-001), TIDAK diuji di sini: audit `school_kecamatan_update` dan
// `school_kabupaten_update` (hanya saat berubah, satu baris per field, entity_type='school' dan entity_id benar,
// `school_name_update` tetap tanpa entity_*).

class SchoolKecamatanKabupatenTest extends TestCase
{
    use RefreshDatabase, CreatesSchoolFixtures;

    private const URI = '/api/v1/schools';

    protected function apiPatch(string $uri, ?string $token = null, array $body = [])
    {
        return $this->patchJson($uri, $body, $token ? ['Authorization' => "Bearer {$token}"] : []);
    }

    protected function uri(School $school): string
    {
        return self::URI . "/{$school->id}";
    }

    /** Sekolah dengan kecamatan dan kabupaten terisi, dibuat langsung lewat model. */
    protected function schoolDenganWilayah(string $name = 'SD Lama'): School
    {
        return School::create(['name' => $name, 'kecamatan' => 'Cileunyi', 'kabupaten' => 'Kabupaten Bandung']);
    }

    // ---------- skema dan model ----------

    /** @test */
    public function kolom_kecamatan_dan_kabupaten_varchar_100_nullable_dan_tanpa_premium_until(): void
    {
        $columns = DB::table('information_schema.columns')
            ->where('table_name', 'schools')
            ->whereIn('column_name', ['kecamatan', 'kabupaten'])
            ->get()
            ->keyBy('column_name');

        foreach (['kecamatan', 'kabupaten'] as $name) {
            $this->assertTrue($columns->has($name), "kolom {$name} tidak ada");
            $this->assertSame(100, (int) $columns[$name]->character_maximum_length, $name);
            $this->assertSame('YES', $columns[$name]->is_nullable, $name);
            $this->assertNull($columns[$name]->column_default, $name);
        }

        // premium_until milik FEAT-PREM-001, bukan migration ini.
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('schools', 'premium_until'));
    }

    /** @test */
    public function fillable_memuat_kecamatan_dan_kabupaten_tetapi_tidak_premium_until(): void
    {
        $fillable = (new School())->getFillable();

        $this->assertContains('kecamatan', $fillable);
        $this->assertContains('kabupaten', $fillable);
        $this->assertNotContains('premium_until', $fillable);
    }

    // ---------- POST /schools ----------

    /** @test */
    public function post_dengan_kecamatan_dan_kabupaten_201_tersimpan_di_database_dan_tanpa_audit(): void
    {
        $sa = $this->fxSuperAdmin('sa_wilayah');

        $response = $this->apiPost(self::URI, $this->fxToken($sa), [
            'name'      => 'SDN 1 Contoh',
            'address'   => 'Jl. Melati 1',
            'kecamatan' => 'Cileunyi',
            'kabupaten' => 'Kabupaten Bandung',
        ])->assertStatus(201)
            ->assertJsonPath('data.kecamatan', 'Cileunyi')
            ->assertJsonPath('data.kabupaten', 'Kabupaten Bandung');

        // Bukan hanya ada di respons: benar-benar tersimpan (bukan dibuang diam-diam oleh $fillable).
        $this->assertDatabaseHas('schools', [
            'id'        => $response->json('data.id'),
            'name'      => 'SDN 1 Contoh',
            'kecamatan' => 'Cileunyi',
            'kabupaten' => 'Kabupaten Bandung',
        ]);

        // Addendum QR/School bagian 3: POST /schools tidak menulis audit.
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function post_tanpa_kecamatan_dan_kabupaten_201_nilai_null_dan_tanpa_audit(): void
    {
        $sa = $this->fxSuperAdmin('sa_wilayah');

        $response = $this->apiPost(self::URI, $this->fxToken($sa), ['name' => 'SDN 2 Contoh'])
            ->assertStatus(201)
            ->assertJsonPath('data.kecamatan', null)
            ->assertJsonPath('data.kabupaten', null);

        $school = School::findOrFail($response->json('data.id'));
        $this->assertNull($school->kecamatan);
        $this->assertNull($school->kabupaten);
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function post_hanya_kecamatan_atau_hanya_kabupaten_masing_masing_tersimpan(): void
    {
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        $a = $this->apiPost(self::URI, $token, ['name' => 'SD A', 'kecamatan' => 'Coblong'])->assertStatus(201);
        $b = $this->apiPost(self::URI, $token, ['name' => 'SD B', 'kabupaten' => 'Kota Bandung'])->assertStatus(201);

        $this->assertDatabaseHas('schools', ['id' => $a->json('data.id'), 'kecamatan' => 'Coblong', 'kabupaten' => null]);
        $this->assertDatabaseHas('schools', ['id' => $b->json('data.id'), 'kecamatan' => null, 'kabupaten' => 'Kota Bandung']);
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function post_string_kosong_dan_spasi_menjadi_null(): void
    {
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        $response = $this->apiPost(self::URI, $token, ['name' => 'SD Kosong', 'kecamatan' => '', 'kabupaten' => '   '])
            ->assertStatus(201)
            ->assertJsonPath('data.kecamatan', null)
            ->assertJsonPath('data.kabupaten', null);

        $this->assertDatabaseHas('schools', ['id' => $response->json('data.id'), 'kecamatan' => null, 'kabupaten' => null]);
    }

    /** @test */
    public function post_100_karakter_diterima_dan_101_karakter_ditolak_422_tanpa_sekolah_baru(): void
    {
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));
        $ok = str_repeat('a', 100);

        $this->apiPost(self::URI, $token, ['name' => 'SD Batas', 'kecamatan' => $ok, 'kabupaten' => $ok])
            ->assertStatus(201)
            ->assertJsonPath('data.kecamatan', $ok);

        $before = School::count();

        foreach (['kecamatan', 'kabupaten'] as $field) {
            $this->apiPost(self::URI, $token, ['name' => "SD Panjang {$field}", $field => str_repeat('a', 101)])
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'validation_failed');
        }

        $this->assertSame($before, School::count());
        $this->assertSame(0, AuditLog::count());
    }

    // ---------- PATCH /schools/{id}: berhasil ----------

    /** @test */
    public function patch_hanya_name_tidak_menyentuh_kecamatan_dan_kabupaten(): void
    {
        $school = $this->schoolDenganWilayah();
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        $this->apiPatch($this->uri($school), $token, ['name' => 'SD Baru'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'SD Baru')
            ->assertJsonPath('data.kecamatan', 'Cileunyi')
            ->assertJsonPath('data.kabupaten', 'Kabupaten Bandung');

        $fresh = $school->fresh();
        $this->assertSame('SD Baru', $fresh->name);
        $this->assertSame('Cileunyi', $fresh->kecamatan);
        $this->assertSame('Kabupaten Bandung', $fresh->kabupaten);
    }

    /** @test */
    public function patch_hanya_kecamatan_tanpa_name_200_dan_field_lain_tidak_berubah(): void
    {
        $school = $this->schoolDenganWilayah();
        $school->update(['address' => 'Jl. Contoh 1']);
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        $this->apiPatch($this->uri($school), $token, ['kecamatan' => 'Rancaekek'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'SD Lama')
            ->assertJsonPath('data.kecamatan', 'Rancaekek')
            ->assertJsonPath('data.kabupaten', 'Kabupaten Bandung');

        $fresh = $school->fresh();
        $this->assertSame('SD Lama', $fresh->name);
        $this->assertSame('Rancaekek', $fresh->kecamatan);
        $this->assertSame('Kabupaten Bandung', $fresh->kabupaten);
        $this->assertSame('Jl. Contoh 1', $fresh->address);
    }

    /** @test */
    public function patch_hanya_kabupaten_tanpa_name_200_dan_field_lain_tidak_berubah(): void
    {
        $school = $this->schoolDenganWilayah();
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        $this->apiPatch($this->uri($school), $token, ['kabupaten' => 'Kota Bandung'])
            ->assertStatus(200)
            ->assertJsonPath('data.kabupaten', 'Kota Bandung')
            ->assertJsonPath('data.kecamatan', 'Cileunyi');

        $fresh = $school->fresh();
        $this->assertSame('SD Lama', $fresh->name);
        $this->assertSame('Cileunyi', $fresh->kecamatan);
        $this->assertSame('Kota Bandung', $fresh->kabupaten);
    }

    /** @test */
    public function patch_kombinasi_name_kecamatan_dan_kabupaten_sekaligus(): void
    {
        $school = $this->schoolDenganWilayah();
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        $this->apiPatch($this->uri($school), $token, ['name' => 'SD Gabung', 'kecamatan' => 'Ujungberung', 'kabupaten' => 'Kota Bandung'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'SD Gabung')
            ->assertJsonPath('data.kecamatan', 'Ujungberung')
            ->assertJsonPath('data.kabupaten', 'Kota Bandung');

        $this->assertDatabaseHas('schools', ['id' => $school->id, 'name' => 'SD Gabung', 'kecamatan' => 'Ujungberung', 'kabupaten' => 'Kota Bandung']);

        // name + salah satu wilayah saja.
        $this->apiPatch($this->uri($school), $token, ['name' => 'SD Gabung 2', 'kabupaten' => 'Kabupaten Sumedang'])
            ->assertStatus(200);

        $this->assertDatabaseHas('schools', ['id' => $school->id, 'name' => 'SD Gabung 2', 'kecamatan' => 'Ujungberung', 'kabupaten' => 'Kabupaten Sumedang']);
    }

    /** @test */
    public function patch_null_dan_string_kosong_menghapus_nilai_dengan_200_bukan_422(): void
    {
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        // Inilah alasan aturan "minimal salah satu" memakai array_key_exists, bukan required_without.
        $bodies = [
            'kecamatan null'   => [['kecamatan' => null], 'kecamatan'],
            'kabupaten null'   => [['kabupaten' => null], 'kabupaten'],
            'kecamatan kosong' => [['kecamatan' => ''], 'kecamatan'],
            'kabupaten kosong' => [['kabupaten' => ''], 'kabupaten'],
            'kecamatan spasi'  => [['kecamatan' => '   '], 'kecamatan'],
        ];

        foreach ($bodies as $label => [$body, $field]) {
            $school = $this->schoolDenganWilayah("SD Hapus {$label}");
            $other = $field === 'kecamatan' ? 'kabupaten' : 'kecamatan';
            $otherValue = $school->{$other};

            $this->apiPatch($this->uri($school), $token, $body)
                ->assertStatus(200)
                ->assertJsonPath("data.{$field}", null);

            $fresh = $school->fresh();
            $this->assertNull($fresh->{$field}, $label);
            $this->assertSame($otherValue, $fresh->{$other}, "{$label}: field lain tidak boleh ikut terhapus");
            $this->assertSame("SD Hapus {$label}", $fresh->name, $label);
        }
    }

    /** @test */
    public function patch_nilai_sama_200_tanpa_perubahan(): void
    {
        $school = $this->schoolDenganWilayah();
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));
        $updatedAt = $school->fresh()->updated_at;

        $this->apiPatch($this->uri($school), $token, ['kecamatan' => 'Cileunyi', 'kabupaten' => 'Kabupaten Bandung'])
            ->assertStatus(200)
            ->assertJsonPath('data.kecamatan', 'Cileunyi');

        $this->assertEquals($updatedAt, $school->fresh()->updated_at, 'nilai sama = no-op, tidak ada penulisan');
    }

    // ---------- PATCH: validasi ----------

    /** @test */
    public function patch_tanpa_name_kecamatan_dan_kabupaten_422_validation_failed(): void
    {
        $school = $this->schoolDenganWilayah();
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        $this->apiPatch($this->uri($school), $token, [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed');

        $fresh = $school->fresh();
        $this->assertSame('SD Lama', $fresh->name);
        $this->assertSame('Cileunyi', $fresh->kecamatan);
        $this->assertSame('Kabupaten Bandung', $fresh->kabupaten);
    }

    /** @test */
    public function patch_name_null_atau_kosong_tetap_422_walau_kecamatan_valid_dikirim_dan_tidak_ada_yang_berubah(): void
    {
        $school = $this->schoolDenganWilayah();
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        foreach ([null, '', '   '] as $name) {
            $this->apiPatch($this->uri($school), $token, ['name' => $name, 'kecamatan' => 'Rancaekek'])
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'validation_failed');
        }

        $fresh = $school->fresh();
        $this->assertSame('SD Lama', $fresh->name);
        $this->assertSame('Cileunyi', $fresh->kecamatan, 'request ditolak seluruhnya, kecamatan tidak boleh ikut berubah');
    }

    /** @test */
    public function patch_lebih_dari_100_karakter_422_dan_100_karakter_diterima(): void
    {
        $school = $this->schoolDenganWilayah();
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        foreach (['kecamatan', 'kabupaten'] as $field) {
            $this->apiPatch($this->uri($school), $token, [$field => str_repeat('a', 101)])
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'validation_failed');
        }

        $this->assertSame('Cileunyi', $school->fresh()->kecamatan);

        $ok = str_repeat('b', 100);
        $this->apiPatch($this->uri($school), $token, ['kecamatan' => $ok])
            ->assertStatus(200)
            ->assertJsonPath('data.kecamatan', $ok);
    }

    /** @test */
    public function patch_nama_milik_sekolah_lain_tetap_422_dan_kecamatan_tanpa_name_tidak_memicu_cek_unik(): void
    {
        $school = $this->schoolDenganWilayah('SD Satu');
        $this->fxSchool('SD Dua');
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        $this->apiPatch($this->uri($school), $token, ['name' => 'SD Dua', 'kecamatan' => 'Baru'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed');
        $this->assertSame('Cileunyi', $school->fresh()->kecamatan);

        $this->apiPatch($this->uri($school), $token, ['kecamatan' => 'Baru'])->assertStatus(200);
        $this->assertSame('Baru', $school->fresh()->kecamatan);
    }

    // ---------- PATCH: protected_field ----------

    /** @test */
    public function patch_field_selain_tiga_yang_diizinkan_422_protected_field_dan_tidak_ada_yang_berubah(): void
    {
        $school = $this->schoolDenganWilayah();
        $school->update(['address' => 'Jl. Contoh 1']);
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        $extras = [
            'address'        => 'Jl. Diubah 9',
            'logo'           => 'x.png',
            'logo_path'      => 'logos/x.png',
            'id'             => 999,
            'school_id'      => 999,
            'teachers_count' => 5,
            'premium_until'  => '2027-01-31T16:59:59Z',
        ];

        foreach ($extras as $field => $value) {
            // Sendirian, bersama field valid, dan bersama kecamatan saja: seluruh request ditolak.
            foreach ([[$field => $value], ['name' => 'SD Baru', $field => $value], ['kecamatan' => 'Baru', $field => $value]] as $body) {
                $response = $this->apiPatch($this->uri($school), $token, $body)
                    ->assertStatus(422)
                    ->assertJsonPath('error.code', 'protected_field');

                $this->assertSame($field, $response->json('error.details.0.field'), $field);
            }
        }

        $fresh = $school->fresh();
        $this->assertSame('SD Lama', $fresh->name);
        $this->assertSame('Cileunyi', $fresh->kecamatan);
        $this->assertSame('Kabupaten Bandung', $fresh->kabupaten);
        $this->assertSame('Jl. Contoh 1', $fresh->address);
        $this->assertNull($fresh->logo_path);
    }

    // ---------- otorisasi ----------

    /** @test */
    public function role_selain_super_admin_403_dan_data_tidak_berubah(): void
    {
        $school = $this->schoolDenganWilayah();
        $hm = $this->fxHeadmaster($school, '1001');
        $teacher = $this->fxTeacher($school, '2001');
        $student = $this->fxStudent($school, '0051110001');

        foreach ([$hm, $teacher, $student] as $user) {
            $this->apiPatch($this->uri($school), $this->fxToken($user), ['kecamatan' => 'Diretas'])
                ->assertStatus(403)
                ->assertJsonPath('error.code', 'forbidden');

            $this->apiPost(self::URI, $this->fxToken($user), ['name' => 'SD Ilegal', 'kecamatan' => 'X'])
                ->assertStatus(403);
        }

        $this->assertSame('Cileunyi', $school->fresh()->kecamatan);
        $this->assertDatabaseMissing('schools', ['name' => 'SD Ilegal']);
    }

    /** @test */
    public function tanpa_token_401_dan_id_tidak_ada_404(): void
    {
        $school = $this->schoolDenganWilayah();

        $this->apiPatch($this->uri($school), null, ['kecamatan' => 'X'])->assertStatus(401);

        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));
        $this->apiPatch(self::URI . '/999999', $token, ['kecamatan' => 'X'])->assertStatus(404);

        $this->assertSame('Cileunyi', $school->fresh()->kecamatan);
    }

    // ---------- GET dan bentuk resource ----------

    /** @test */
    public function sekolah_lama_dengan_kolom_null_tetap_berfungsi_di_get_list_get_detail_dan_patch_name(): void
    {
        $school = $this->fxSchool('SD Lama Sekali'); // dibuat tanpa kedua kolom
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        $list = $this->apiGet(self::URI, $token)->assertStatus(200);
        $row = collect($list->json('data'))->firstWhere('id', $school->id);
        $this->assertNotNull($row);
        $this->assertArrayHasKey('kecamatan', $row);
        $this->assertArrayHasKey('kabupaten', $row);
        $this->assertNull($row['kecamatan']);
        $this->assertNull($row['kabupaten']);

        $this->apiGet($this->uri($school), $token)
            ->assertStatus(200)
            ->assertJsonPath('data.kecamatan', null)
            ->assertJsonPath('data.kabupaten', null);

        $this->apiPatch($this->uri($school), $token, ['name' => 'SD Lama Diganti'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'SD Lama Diganti')
            ->assertJsonPath('data.kecamatan', null);
    }

    /** @test */
    public function urutan_field_resource_berakhir_dengan_kecamatan_lalu_kabupaten_tanpa_premium_until(): void
    {
        $school = $this->schoolDenganWilayah();
        $token = $this->fxToken($this->fxSuperAdmin('sa_wilayah'));

        // Detail dan list membawa counts; PATCH dan POST tidak. Kedua field baru selalu paling akhir.
        $detail = array_keys($this->apiGet($this->uri($school), $token)->assertStatus(200)->json('data'));
        $this->assertSame(['kecamatan', 'kabupaten'], array_slice($detail, -2));
        $this->assertLessThan(array_search('kecamatan', $detail), array_search('students_count', $detail));

        $patch = array_keys($this->apiPatch($this->uri($school), $token, ['kecamatan' => 'Baru'])->assertStatus(200)->json('data'));
        $this->assertSame(['kecamatan', 'kabupaten'], array_slice($patch, -2));

        $created = array_keys($this->apiPost(self::URI, $token, ['name' => 'SD Urutan'])->assertStatus(201)->json('data'));
        $this->assertSame(['kecamatan', 'kabupaten'], array_slice($created, -2));

        foreach ([$detail, $patch, $created] as $keys) {
            $this->assertNotContains('premium_until', $keys, 'premium_until milik FEAT-PREM-001');
        }
    }

    // ---------- audit nama tidak terganggu ----------

    /** @test */
    public function perubahan_name_bersama_kecamatan_tetap_menulis_tepat_satu_baris_school_name_update(): void
    {
        // Hanya audit NAMA yang diuji (perilaku lama). Audit kecamatan/kabupaten TERTUNDA ke FEAT-AUDIT-001.
        $school = $this->schoolDenganWilayah();
        $sa = $this->fxSuperAdmin('sa_wilayah');

        $this->apiPatch($this->uri($school), $this->fxToken($sa), ['name' => 'SD Berubah', 'kecamatan' => 'Baru'])
            ->assertStatus(200);

        $rows = AuditLog::where('action', 'school_name_update')->get();
        $this->assertCount(1, $rows);
        $this->assertSame($sa->id, $rows[0]->actor_user_id);
        $this->assertNull($rows[0]->target_user_id);

        // Nama sama + hanya wilayah berubah: tidak ada baris school_name_update tambahan.
        $this->apiPatch($this->uri($school), $this->fxToken($sa), ['name' => 'SD Berubah', 'kabupaten' => 'Kota Cimahi'])
            ->assertStatus(200);
        $this->assertSame(1, AuditLog::where('action', 'school_name_update')->count());
    }
}
