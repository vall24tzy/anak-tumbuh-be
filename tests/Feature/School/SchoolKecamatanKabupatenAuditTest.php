<?php

namespace Tests\Feature\School;

use App\Models\AuditLog;
use App\Models\School;
use App\Models\User;
use App\Services\User\AuditLogService;
use ArrayObject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSchoolFixtures;
use Tests\TestCase;

// FEAT-SCHOOL-001 (BAGIAN AUDIT) - audit perubahan kecamatan dan kabupaten sekolah.
// SoT: SoT-Amendment-FEAT bagian 6 (K-3) dan 7; addendum FEAT-QR-Cards-School bagian 2.3 (Audit) dan 3;
// errata DB FEAT bagian 4 (nilai per action); FEAT-AUDIT-001 (kolom entity_type/entity_id, AuditLog::ENTITY_SCHOOL).
//
// Yang dikunci:
//   - kecamatan berubah  -> satu baris `school_kecamatan_update`; kabupaten berubah -> satu baris
//     `school_kabupaten_update`; beberapa field sekaligus -> satu baris per field (name tetap `school_name_update`)
//   - tiap baris wilayah: actor = Super Admin, target_user_id null, entity_type 'school', entity_id = id sekolah
//   - `school_name_update` TIDAK berubah: tetap tanpa entity_* (aksi lama tidak diubah)
//   - D-14: hanya bila nilai BENAR-BENAR berubah (sama setelah trim, null ke null, "" ke null = tanpa audit);
//     hapus nilai (nilai ke null) dan isi nilai (null ke nilai) dihitung berubah
//   - request gagal (401/403/404/422) = nol baris audit APA PUN; pada 422 nilai wilayah juga tidak tersimpan
//   - audit ditulis SETELAH transaksi simpan commit (bukan di dalam closure transaksi)

class SchoolKecamatanKabupatenAuditTest extends TestCase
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

    /** Sekolah dengan kecamatan dan kabupaten terisi, dibuat langsung lewat model (tanpa audit). */
    protected function schoolDenganWilayah(string $name = 'SD Lama'): School
    {
        return School::create(['name' => $name, 'kecamatan' => 'Cileunyi', 'kabupaten' => 'Kabupaten Bandung']);
    }

    // ---------- satu field berubah ----------

    /** @test */
    public function hanya_kecamatan_berubah_menulis_tepat_satu_baris_school_kecamatan_update_dengan_identitas_sekolah(): void
    {
        $school = $this->schoolDenganWilayah();
        $sa = $this->fxSuperAdmin('sa_audit');

        $this->apiPatch($this->uri($school), $this->fxToken($sa), ['kecamatan' => 'Coblong'])->assertStatus(200);

        $this->assertSame(1, AuditLog::count());
        $log = AuditLog::where('action', 'school_kecamatan_update')->first();
        $this->assertNotNull($log);
        $this->assertSame($sa->id, $log->actor_user_id);
        $this->assertNull($log->target_user_id);
        $this->assertSame(AuditLog::ENTITY_SCHOOL, $log->entity_type);
        $this->assertSame('school', $log->entity_type);
        $this->assertSame($school->id, (int) $log->entity_id);
    }

    /** @test */
    public function hanya_kabupaten_berubah_menulis_tepat_satu_baris_school_kabupaten_update_dengan_identitas_sekolah(): void
    {
        $school = $this->schoolDenganWilayah();
        $sa = $this->fxSuperAdmin('sa_audit');

        $this->apiPatch($this->uri($school), $this->fxToken($sa), ['kabupaten' => 'Kota Cimahi'])->assertStatus(200);

        $this->assertSame(1, AuditLog::count());
        $log = AuditLog::where('action', 'school_kabupaten_update')->first();
        $this->assertNotNull($log);
        $this->assertSame($sa->id, $log->actor_user_id);
        $this->assertNull($log->target_user_id);
        $this->assertSame('school', $log->entity_type);
        $this->assertSame($school->id, (int) $log->entity_id);
    }

    // ---------- beberapa field sekaligus ----------

    /** @test */
    public function name_kecamatan_dan_kabupaten_berubah_sekaligus_menulis_tiga_baris_dan_name_tetap_tanpa_entity(): void
    {
        $school = $this->schoolDenganWilayah();
        $sa = $this->fxSuperAdmin('sa_audit');

        $this->apiPatch($this->uri($school), $this->fxToken($sa), [
            'name' => 'SD Berubah', 'kecamatan' => 'Coblong', 'kabupaten' => 'Kota Bandung',
        ])->assertStatus(200);

        $this->assertSame(3, AuditLog::count());
        foreach (['school_name_update', 'school_kecamatan_update', 'school_kabupaten_update'] as $action) {
            $this->assertSame(1, AuditLog::where('action', $action)->count(), $action);
        }

        $name = AuditLog::where('action', 'school_name_update')->first();
        $this->assertNull($name->target_user_id);
        $this->assertNull($name->entity_type, 'school_name_update sengaja tanpa entity_* (aksi lama tidak diubah)');
        $this->assertNull($name->entity_id);

        foreach (['school_kecamatan_update', 'school_kabupaten_update'] as $action) {
            $log = AuditLog::where('action', $action)->first();
            $this->assertSame($sa->id, $log->actor_user_id, $action);
            $this->assertNull($log->target_user_id, $action);
            $this->assertSame('school', $log->entity_type, $action);
            $this->assertSame($school->id, (int) $log->entity_id, $action);
        }
    }

    /** @test */
    public function name_berubah_tanpa_wilayah_tetap_hanya_school_name_update_tanpa_entity(): void
    {
        $school = $this->schoolDenganWilayah();
        $sa = $this->fxSuperAdmin('sa_audit');

        $this->apiPatch($this->uri($school), $this->fxToken($sa), ['name' => 'SD Nama Baru'])->assertStatus(200);

        $this->assertSame(1, AuditLog::count());
        $log = AuditLog::first();
        $this->assertSame('school_name_update', $log->action);
        $this->assertNull($log->entity_type);
        $this->assertNull($log->entity_id);
    }

    /** @test */
    public function name_sama_dengan_wilayah_berubah_hanya_menulis_audit_wilayah(): void
    {
        $school = $this->schoolDenganWilayah('SD Tetap');
        $sa = $this->fxSuperAdmin('sa_audit');

        $this->apiPatch($this->uri($school), $this->fxToken($sa), ['name' => 'SD Tetap', 'kecamatan' => 'Baru'])
            ->assertStatus(200);

        $this->assertSame(0, AuditLog::where('action', 'school_name_update')->count());
        $this->assertSame(1, AuditLog::where('action', 'school_kecamatan_update')->count());
        $this->assertSame(1, AuditLog::count());
    }

    // ---------- D-14: hanya bila benar-benar berubah ----------

    /** @test */
    public function nilai_sama_termasuk_setelah_trim_200_tanpa_baris_audit(): void
    {
        $school = $this->schoolDenganWilayah();
        $token = $this->fxToken($this->fxSuperAdmin('sa_audit'));

        $this->apiPatch($this->uri($school), $token, ['kecamatan' => 'Cileunyi', 'kabupaten' => 'Kabupaten Bandung'])
            ->assertStatus(200);
        $this->apiPatch($this->uri($school), $token, ['kecamatan' => '  Cileunyi  ', 'kabupaten' => '  Kabupaten Bandung '])
            ->assertStatus(200);

        $this->assertSame(0, AuditLog::count());
        $this->assertSame('Cileunyi', $school->fresh()->kecamatan);
        $this->assertSame('Kabupaten Bandung', $school->fresh()->kabupaten);
    }

    /** @test */
    public function null_ke_null_dan_string_kosong_ke_null_200_tanpa_baris_audit(): void
    {
        $school = School::create(['name' => 'SD Tanpa Wilayah']);
        $token = $this->fxToken($this->fxSuperAdmin('sa_audit'));

        $this->apiPatch($this->uri($school), $token, ['kecamatan' => null, 'kabupaten' => null])->assertStatus(200);
        $this->apiPatch($this->uri($school), $token, ['kecamatan' => '', 'kabupaten' => ''])->assertStatus(200);

        $this->assertSame(0, AuditLog::count());
        $this->assertNull($school->fresh()->kecamatan);
        $this->assertNull($school->fresh()->kabupaten);
    }

    /** @test */
    public function menghapus_nilai_lewat_null_atau_string_kosong_dihitung_berubah_dan_menulis_satu_baris(): void
    {
        $school = $this->schoolDenganWilayah();
        $token = $this->fxToken($this->fxSuperAdmin('sa_audit'));

        $this->apiPatch($this->uri($school), $token, ['kecamatan' => null])->assertStatus(200);
        $this->assertNull($school->fresh()->kecamatan);
        $this->assertSame(1, AuditLog::where('action', 'school_kecamatan_update')->count());

        $this->apiPatch($this->uri($school), $token, ['kabupaten' => ''])->assertStatus(200);
        $this->assertNull($school->fresh()->kabupaten);
        $this->assertSame(1, AuditLog::where('action', 'school_kabupaten_update')->count());

        $this->assertSame(2, AuditLog::count());
    }

    /** @test */
    public function mengisi_nilai_dari_null_dihitung_berubah_dan_menulis_satu_baris(): void
    {
        $school = School::create(['name' => 'SD Kosong']);
        $token = $this->fxToken($this->fxSuperAdmin('sa_audit'));

        $this->apiPatch($this->uri($school), $token, ['kecamatan' => 'Coblong', 'kabupaten' => 'Kota Bandung'])
            ->assertStatus(200);

        $this->assertSame(1, AuditLog::where('action', 'school_kecamatan_update')->count());
        $this->assertSame(1, AuditLog::where('action', 'school_kabupaten_update')->count());
        $this->assertSame(2, AuditLog::count());
    }

    /** @test */
    public function setiap_perubahan_berturut_turut_tercatat_dan_riwayat_tertelusur_per_sekolah_lewat_entity(): void
    {
        $a = $this->schoolDenganWilayah('SD A');
        $b = $this->schoolDenganWilayah('SD B');
        $token = $this->fxToken($this->fxSuperAdmin('sa_audit'));

        $this->apiPatch($this->uri($a), $token, ['kecamatan' => 'Satu'])->assertStatus(200);
        $this->apiPatch($this->uri($a), $token, ['kecamatan' => 'Dua'])->assertStatus(200);
        $this->apiPatch($this->uri($b), $token, ['kecamatan' => 'Tiga'])->assertStatus(200);

        $this->assertSame(2, AuditLog::where('entity_type', 'school')->where('entity_id', $a->id)->count());
        $this->assertSame(1, AuditLog::where('entity_type', 'school')->where('entity_id', $b->id)->count());
    }

    // ---------- request gagal: nol baris audit APA PUN ----------

    /** @test */
    public function role_selain_super_admin_403_tanpa_token_401_dan_id_tidak_ada_404_tanpa_baris_audit(): void
    {
        $school = $this->schoolDenganWilayah();
        $hm = $this->fxHeadmaster($school, '1001');
        $teacher = $this->fxTeacher($school, '2001');
        $student = $this->fxStudent($school, '0051110001');

        foreach ([$hm, $teacher, $student] as $user) {
            $this->apiPatch($this->uri($school), $this->fxToken($user), ['kecamatan' => 'Diretas', 'kabupaten' => 'Diretas'])
                ->assertStatus(403);
        }

        $this->apiPatch($this->uri($school), null, ['kecamatan' => 'X'])->assertStatus(401);

        $token = $this->fxToken($this->fxSuperAdmin('sa_audit'));
        $this->apiPatch(self::URI . '/999999', $token, ['kecamatan' => 'X'])->assertStatus(404);

        $this->assertSame(0, AuditLog::count());
        $this->assertSame('Cileunyi', $school->fresh()->kecamatan);
        $this->assertSame('Kabupaten Bandung', $school->fresh()->kabupaten);
    }

    /** @test */
    public function validasi_gagal_422_tanpa_baris_audit_dan_nilai_wilayah_tidak_tersimpan(): void
    {
        $school = $this->schoolDenganWilayah('SD Satu');
        $this->fxSchool('SD Dua');
        $token = $this->fxToken($this->fxSuperAdmin('sa_audit'));

        // 101 karakter pada salah satu field, field lain valid dan berubah: seluruh request ditolak.
        $this->apiPatch($this->uri($school), $token, ['kecamatan' => 'Baru', 'kabupaten' => str_repeat('a', 101)])
            ->assertStatus(422);
        $this->apiPatch($this->uri($school), $token, ['kabupaten' => 'Baru', 'kecamatan' => str_repeat('a', 101)])
            ->assertStatus(422);

        // Tanpa ketiga field.
        $this->apiPatch($this->uri($school), $token, [])->assertStatus(422);

        // Field di luar allowlist bersama wilayah yang valid: protected_field, wilayah juga tidak berubah.
        $this->apiPatch($this->uri($school), $token, ['kecamatan' => 'Baru', 'address' => 'Jl. Ilegal'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'protected_field');

        // name null bersama wilayah valid.
        $this->apiPatch($this->uri($school), $token, ['name' => null, 'kecamatan' => 'Baru'])->assertStatus(422);

        // Nama milik sekolah lain bersama wilayah baru: 422, wilayah tidak ikut tersimpan.
        $this->apiPatch($this->uri($school), $token, ['name' => 'SD Dua', 'kecamatan' => 'Baru', 'kabupaten' => 'Baru'])
            ->assertStatus(422);

        $this->assertSame(0, AuditLog::count());
        $fresh = $school->fresh();
        $this->assertSame('SD Satu', $fresh->name);
        $this->assertSame('Cileunyi', $fresh->kecamatan);
        $this->assertSame('Kabupaten Bandung', $fresh->kabupaten);
    }

    /** @test */
    public function post_schools_tetap_tidak_menulis_audit_walau_kecamatan_dan_kabupaten_dikirim(): void
    {
        $token = $this->fxToken($this->fxSuperAdmin('sa_audit'));

        $this->apiPost(self::URI, $token, ['name' => 'SD Baru', 'kecamatan' => 'Coblong', 'kabupaten' => 'Kota Bandung'])
            ->assertStatus(201);

        $this->assertSame(0, AuditLog::count());
    }

    // ---------- audit ditulis SETELAH commit ----------

    /** @test */
    public function audit_ditulis_setelah_transaksi_simpan_commit_bukan_di_dalam_closure_transaksi(): void
    {
        // RefreshDatabase membungkus test dalam satu transaksi; DB::transaction() di service menambah satu tingkat.
        // Bila record() terpanggil DI DALAM closure transaksi, level-nya = dasar + 1. Setelah commit = dasar.
        $levels = new ArrayObject();

        $this->app->bind(AuditLogService::class, fn () => new class($levels) extends AuditLogService {
            public function __construct(private ArrayObject $levels)
            {
            }

            public function record(
                User $actor,
                string $action,
                ?User $target = null,
                ?string $entityType = null,
                ?int $entityId = null,
            ): void {
                $this->levels[$action] = DB::transactionLevel();

                parent::record($actor, $action, $target, $entityType, $entityId);
            }
        });

        $school = $this->schoolDenganWilayah();
        $token = $this->fxToken($this->fxSuperAdmin('sa_audit'));
        $dasar = DB::transactionLevel();

        $this->apiPatch($this->uri($school), $token, [
            'name' => 'SD Berubah', 'kecamatan' => 'Coblong', 'kabupaten' => 'Kota Bandung',
        ])->assertStatus(200);

        foreach (['school_name_update', 'school_kecamatan_update', 'school_kabupaten_update'] as $action) {
            $this->assertArrayHasKey($action, $levels->getArrayCopy(), "{$action} tidak tercatat");
            $this->assertSame($dasar, $levels[$action], "{$action} ditulis di dalam transaksi simpan (harus setelah commit)");
        }

        $this->assertSame(3, AuditLog::count());
    }
}
