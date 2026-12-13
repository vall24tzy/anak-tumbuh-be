<?php

namespace App\Http\Resources\School;

use App\Services\Premium\PremiumResolver;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class SchoolResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'             => $this->id,
            'name'           => $this->name,
            'address'        => $this->address,
            'logo'           => $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null,
            'teachers_count' => $this->whenCounted('teachers'),
            'students_count' => $this->whenCounted('students'),
            // FEAT-SCHOOL-001: kecamatan dan kabupaten (null bila belum diisi).
            'kecamatan'      => $this->kecamatan,
            'kabupaten'      => $this->kabupaten,
            // FEAT-PREM-001 (addendum Premium bagian 2): nilai MENTAH tingkat sekolah, ISO 8601 UTC atau null.
            // Urutan akhir yang ditetapkan: kecamatan, kabupaten, premium_until.
            'premium_until'  => PremiumResolver::isoFromDb($this->resource->getAttribute('premium_until')),
        ];
    }
}
