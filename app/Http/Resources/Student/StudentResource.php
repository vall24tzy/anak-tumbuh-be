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
// tidak berubah. `poin` TIDAK disentuh di sini (penyamaran untuk Student non-premium = FEAT-PREM-002).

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
            'poin'     => $this->poin,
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
}
