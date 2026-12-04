<?php

namespace App\Services\School;

use App\Models\AuditLog;
use App\Models\School;
use App\Services\Upload\UploadService;
use App\Services\User\AuditLogService;
use App\Traits\ConvertsUniqueViolation;
use App\Traits\PaginatesResults;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class SchoolService
{
    use ConvertsUniqueViolation, PaginatesResults;

    public function __construct(
        protected UploadService $uploadService,
        protected AuditLogService $auditLog,
    ) {}

    protected function currentUser()
    {
        return auth('api')->user();
    }

    protected function isSuperAdmin($user): bool
    {
        return $user->role === 'super_admin';
    }

    // F-10 (pola F-15): paginasi bersama (default 20, max 100, urutan id). Daftar global (Super Admin).
    public function index(array $params = [])
    {
        return $this->paginateQuery(School::withCount(['teachers', 'students']), $params);
    }

    public function store(array $data)
    {
        $user = $this->currentUser();

        if (!$this->isSuperAdmin($user)) {
            throw new HttpException(403, 'Hanya Super Admin yang boleh membuat sekolah baru');
        }

        $logoFile = $data['logo'] ?? null;
        unset($data['logo']);

        // F-11 (fallback balapan): `unique:schools,name` di request hanya menolak duplikat sekuensial.
        // Dua POST konkuren dengan nama sama sama-sama lolos validasi, lalu yang kedua menabrak
        // constraint DB schools_name_unique -> dulu 500 (atau, tanpa constraint, duplikat tersimpan).
        // Sekarang jadi 422 validation_failed pada field `name`, bentuk yang sama dengan duplikat biasa.
        // DEPLOY-STORAGE-003 (D-38, S-1): logo diunggah DI DALAM transaksi create yang sama. Bila S3 gagal, baris sekolah
        // ikut rollback, jadi retry tidak kena 422 (nama duplikat) dan sekolah tidak tersimpan tanpa logo yang diminta
        // (logo tidak bisa diunggah ulang lewat PATCH /schools, D-09). Nama file memakai id, jadi unggah baru bisa terjadi
        // setelah INSERT. Bila langkah setelah unggah gagal, file yang baru ditulis dihapus (kompensasi).
        $school = $this->convertUniqueViolation(fn () => DB::transaction(function () use ($data, $logoFile) {
            $school = School::create($data);

            if ($logoFile instanceof UploadedFile) {
                $path = null;

                try {
                    $path = $this->uploadService->upload($logoFile, 'logos', $school->id);
                    $school->update(['logo_path' => $path]);
                } catch (Throwable $e) {
                    if ($path !== null) {
                        try {
                            $this->uploadService->delete($path);
                        } catch (Throwable) {
                            // kompensasi best-effort; exception asli yang dilempar ulang.
                        }
                    }

                    throw $e;
                }
            }

            return $school;
        }), [
            'schools_name_unique' => fn () => ValidationException::withMessages([
                'name' => [trans('validation.unique', ['attribute' => 'name'])],
            ]),
        ]);

        return $school->fresh();
    }

    public function show(int $id)
    {
        $school = School::withCount(['teachers', 'students'])->find($id);

        if (!$school) {
            throw new HttpException(404, 'Sekolah tidak ditemukan');
        }

        return $school;
    }

    /**
     * INTEG-SCHOOL-001 (D-09 FINAL, Matrix #65): ubah data sekolah, Super Admin saja (guard ganda di
     * sini selain middleware, pola store()). Super Admin global -> tidak ada kasus lintas sekolah; id
     * tidak ada -> 404 (D-02). Hanya `name`, `kecamatan`, `kabupaten` yang bisa sampai ke sini
     * (UpdateSchoolRequest menolak sisanya) dan HANYA field yang dikirim yang diubah (FEAT-SCHOOL-001).
     *
     * FEAT-SCHOOL-001 (bagian audit, K-3): perubahan `kecamatan` menulis `school_kecamatan_update` dan
     * perubahan `kabupaten` menulis `school_kabupaten_update` (satu baris per field yang berubah), dengan
     * target_user_id null, entity_type = AuditLog::ENTITY_SCHOOL, dan entity_id = id sekolah. Aturannya sama dengan
     * nama: hanya bila nilai BENAR-BENAR berubah (D-14), ditulis SETELAH transaksi simpan commit. `school_name_update`
     * sengaja TIDAK diubah (tanpa entity_*).
     *
     * D-03 FINAL: aksi dicatat ke audit_logs lewat AuditLogService. D-15 FINAL: action `school_name_update`,
     * target_user_id null (D-03, F-31). D-14 FINAL: dicatat hanya bila nama BENAR-BENAR berubah; "sama" =
     * identik dengan nilai tersimpan setelah normalisasi input yang sama dengan saat menyimpan (trim oleh
     * middleware TrimStrings); beda huruf besar/kecil dihitung berubah. Nama yang sama = no-op: 200, tanpa
     * baris audit. Bila kelak semua PATCH harus tercatat, cukup ubah blok `isDirty` di bawah.
     */
    public function update(int $id, array $data)
    {
        $actor = $this->currentUser();

        if (!$this->isSuperAdmin($actor)) {
            throw new HttpException(403, 'Hanya Super Admin yang boleh mengubah data sekolah');
        }

        $school = School::find($id);

        if (!$school) {
            throw new HttpException(404, 'Sekolah tidak ditemukan');
        }

        foreach (['name', 'kecamatan', 'kabupaten'] as $field) {
            if (array_key_exists($field, $data)) {
                $school->{$field} = $data[$field];
            }
        }

        // Hitung SEBELUM save(): setelah save() isDirty() selalu false.
        $nameChanged      = $school->isDirty('name');
        $kecamatanChanged = $school->isDirty('kecamatan');
        $kabupatenChanged = $school->isDirty('kabupaten');

        // Tidak ada field yang berubah (nilai sama setelah normalisasi): no-op, 200 tanpa penulisan.
        if (!$school->isDirty()) {
            return $school;
        }

        // F-11 (fallback balapan): sama dengan store() — duplikat konkuren -> 422, bukan 500.
        $this->convertUniqueViolation(fn () => DB::transaction(fn () => $school->save()), [
            'schools_name_unique' => fn () => ValidationException::withMessages([
                'name' => [trans('validation.unique', ['attribute' => 'name'])],
            ]),
        ]);

        // D-14: setiap audit hanya bila field-nya benar-benar berubah, ditulis setelah commit (di luar closure
        // transaksi): audit yang gagal di dalam transaksi PostgreSQL membuat transaksi aborted.
        // Nama: tanpa entity_* (aksi lama tidak diubah). Kecamatan/kabupaten: identitas sekolah dicatat (K-3).
        if ($nameChanged) {
            $this->auditLog->record($actor, 'school_name_update');
        }

        if ($kecamatanChanged) {
            $this->auditLog->record($actor, 'school_kecamatan_update', null, AuditLog::ENTITY_SCHOOL, $school->id);
        }

        if ($kabupatenChanged) {
            $this->auditLog->record($actor, 'school_kabupaten_update', null, AuditLog::ENTITY_SCHOOL, $school->id);
        }

        return $school->fresh();
    }
}