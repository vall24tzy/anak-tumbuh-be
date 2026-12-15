<?php

namespace App\Http\Resources\Student;

// INTEG-QR-001 (Matrix #69): bentuk elemen GET /students (LIST) = StudentResource
// + qr_regenerated_at, HANYA bila pemanggil Teacher atau (FEAT-ADMIN-001, DS-07) Super Admin. Sengaja kelas terpisah dan
// BUKAN perubahan StudentResource, karena StudentResource juga dipakai
// GET /students/{id} dan POST /students; kedua endpoint itu tidak boleh memuat
// field ini (keputusan: field hanya di list).
//
// Sumber data: qr_tokens.regenerated_at (relasi Student::qrToken(), di-eager-load
// oleh StudentService::indexQueryForTeacher() agar tidak ada N+1). Format ISO 8601
// UTC dengan akhiran Z; null bila token belum pernah diregenerasi (token awal
// dibuat saat POST /students tanpa regenerated_at).

class StudentListResource extends StudentResource
{
    public function toArray($request): array
    {
        $data = $this->baseFields();

        // FEAT-ADMIN-001 (DS-07, Matrix #69): Super Admin juga melihat field ini, hanya di LIST.
        if (in_array(auth('api')->user()?->role, ['teacher', 'super_admin'], true)) {
            $data['qr_regenerated_at'] = $this->qrToken?->regenerated_at
                ?->clone()
                ->utc()
                ->toIso8601ZuluString();
        }

        // FEAT-PREM-001: field premium paling akhir, sesudah qr_regenerated_at (addendum Premium bagian 2).
        // FEAT-ADMIN-004: untuk Super Admin premiumFields() juga memuat premium_sources (nilai mentah per tingkat).
        $data = [...$data, ...$this->premiumFields()];

        // FEAT-ADMIN-004 (K2): `rombel` {id, name, grade_level, academic_year_id} atau null, paling akhir. Hanya ada
        // bila service memasangnya (Super Admin); role lain tidak pernah menerima kuncinya.
        if ($this->resource->relationLoaded('activeRombelInfo')) {
            $data['rombel'] = $this->resource->getRelation('activeRombelInfo');
        }

        return $data;
    }
}
