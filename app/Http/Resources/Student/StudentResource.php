<?php

namespace App\Http\Resources\Student;

use App\Services\Premium\PremiumResolver;
use App\Services\Premium\PremiumStatus;
use Illuminate\Http\Resources\Json\JsonResource;

// Field administratif FINAL (API Contract v1.2 §17): fullname, nisn, gender, photo.
// TIDAK ADA classroom/grade_level (Risk #1, DB Design v1.5) — current placement
// punya endpoint sendiri: GET /students/{id}/class-assignments.
//
// FEAT-PREM-001 (addendum FEAT-Premium bagian 2): is_premium dan premium_until (efektif) ditaruh di AKHIR dan HANYA
// bila service memasang PremiumStatus lewat PremiumResolver::attach() (GET /students dan GET /students/{id}).
// POST/PATCH /students, reset-password, dan lifecycle memakai resource ini tanpa PremiumStatus, jadi bentuknya
// tidak berubah.
//
// FEAT-PREM-002 (DF-11; addendum Premium bagian 4): `poin` disamarkan (null, key tetap ada) HANYA bila PEMANGGIL
// adalah Student non-premium. Penyamaran dilakukan di SATU tempat ini; StudentListResource mewarisinya (GET /students
// dan GET /students/{id} memakai resource yang sama), jadi tidak boleh ditambal per endpoint. Penentuan memakai ROLE
// pemanggil: SA, HM, dan Teacher (termasuk lewat POST/PATCH /students) selalu melihat poin. Student hanya dapat
// melihat dirinya sendiri; status premium baris dibaca dari PremiumStatus yang dipasang service; status yang tidak
// diketahui diperlakukan non-premium (fail-closed).

class StudentResource extends JsonResource
{
    public function toArray($request): array
    {
        return [...$this->baseFields(), ...$this->premiumFields()];
    }

    /** Field lama, urutan tidak berubah. StudentListResource menyisipkan qr_regenerated_at sebelum field premium. */
    protected function baseFields(): array
    {
        return [
            'id'       => $this->id,
            'fullname' => $this->fullname,
            'nisn'     => $this->nisn,
            'gender'   => $this->gender,
            // F-06: URL endpoint terotorisasi (butuh Authorization), bukan URL storage publik.
            'photo'    => $this->photo_path ? route('students.photo', ['id' => $this->id]) : null,
            'poin'     => $this->poinHiddenForCaller() ? null : $this->poin,
            'status'   => $this->status,
            'school'   => [
                'id'   => $this->school->id,
                'name' => $this->school->name,
            ],
            'username' => $this->user->username,
        ];
    }

    /** @return array{is_premium?: bool, premium_until?: ?string, premium_sources?: array} */
    protected function premiumFields(): array
    {
        if (!$this->resource->relationLoaded('premiumStatus')) {
            return [];
        }

        /** @var PremiumStatus $premium */
        $premium = $this->resource->getRelation('premiumStatus');

        $fields = [
            'is_premium'    => $premium->isPremium,
            'premium_until' => PremiumResolver::iso($premium->effectiveUntil),
        ];

        // Nilai mentah per tingkat: hanya Super Admin pada GET /students/{id} (service yang memasangnya).
        if ($premium->exposeSources) {
            $fields['premium_sources'] = $premium->sourcesIso();
        }

        return $fields;
    }

    /** True bila pemanggil Student dan siswa yang ditampilkan tidak terbukti premium (poin disamarkan). */
    protected function poinHiddenForCaller(): bool
    {
        $caller = auth('api')->user();

        if (!$caller || $caller->role !== 'student') {
            return false;
        }

        if (!$this->resource->relationLoaded('premiumStatus')) {
            return true;
        }

        return !$this->resource->getRelation('premiumStatus')->isPremium;
    }
}
