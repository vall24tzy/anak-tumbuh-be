<?php

namespace App\Http\Resources\Premium;

use App\Services\Premium\PremiumResolver;
use Illuminate\Http\Resources\Json\JsonResource;

// FEAT-PREM-001 (addendum FEAT-Premium bagian 3.5): item GET /schools/{school_id}/rombels, Super Admin saja.
// Sengaja BUKAN perubahan RombelResource: resource itu dipakai Headmaster/Teacher dan tidak boleh memuat
// premium_until (kepala sekolah tidak mengatur premium kelasnya; Matrix #72).

class RombelPremiumResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'               => $this->id,
            'name'             => $this->name,
            'grade_level'      => $this->grade_level,
            'academic_year_id' => $this->academic_year_id,
            'premium_until'    => PremiumResolver::isoFromDb($this->resource->getAttribute('premium_until')),
            // FEAT-ADMIN-003 (DS-06): hanya untuk melihat; diisi PremiumService::rombelsOfSchool().
            'wali_kelas'       => $this->resource->getAttribute('wali_kelas') ?? [],
            'student_count'    => (int) $this->resource->getAttribute('student_count'),
            'qr_pending_count' => (int) $this->resource->getAttribute('qr_pending_count'),
        ];
    }
}
