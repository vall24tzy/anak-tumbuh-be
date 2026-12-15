<?php

namespace App\Http\Resources\User;

use App\Models\Student;
use App\Services\Premium\PremiumResolver;
use App\Services\Student\StudentClassAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return match ($this->role) {
            'headmaster' => $this->staffProfile($this->headmaster),
            'teacher'    => $this->staffProfile($this->teacher),
            'student'    => [
                'id'     => $this->id,
                'role'   => $this->role,
                'name'   => $this->student?->fullname,
                'nisn'   => $this->student?->nisn,
                'school' => $this->schoolData($this->student?->school),
                // INTEG-ME-001 (Matrix #67, D-08): hanya Student; field lama di atas tidak berubah.
                'rombel' => $this->activeRombel($this->student),
                'photo'  => $this->photoUrl($this->student),
                // FEAT-PREM-001 (addendum Premium bagian 2): hanya Student, di AKHIR; role lain tidak berubah.
                ...$this->premiumFields($this->student),
            ],
            default => [ // super_admin — belum punya tabel profil & belum punya school
                'id'   => $this->id,
                'role' => $this->role,
                'name' => $this->username,
            ],
        };
    }

    private function staffProfile($profile): array
    {
        return [
            'id'     => $this->id,
            'role'   => $this->role,
            'name'   => $profile?->fullname,
            'nip'    => $profile?->nip,
            // FEAT-SCHOOL-002: hanya staf (Headmaster, Teacher); Student tetap memakai schoolData().
            'school' => $this->staffSchoolData($profile?->school),
        ];
    }

    private function schoolData($school): ?array
    {
        return $school ? ['id' => $school->id, 'name' => $school->name] : null;
    }

    /**
     * FEAT-SCHOOL-002 (addendum Auth-Me-School): school milik staf memuat TEPAT empat kunci,
     * berurutan: id, name, kecamatan, kabupaten. Kunci wilayah tetap ada dengan nilai null bila
     * belum diisi Super Admin. Sengaja terpisah dari schoolData() (dipakai Student, tidak berubah).
     * Jangan menambah field lain (premium_until, address, dst.): tidak termasuk kontrak.
     */
    private function staffSchoolData($school): ?array
    {
        return $school ? [
            'id'        => $school->id,
            'name'      => $school->name,
            'kecamatan' => $school->kecamatan,
            'kabupaten' => $school->kabupaten,
        ] : null;
    }

    /**
     * INTEG-ME-001: rombel dari assignment aktif pada Academic Year yang sedang active di
     * sekolah Student. Memakai resolver yang SAMA dengan dashboard/student (deterministik;
     * DB Design §5.9 membolehkan assignment aktif di >1 tahun ajaran), bukan query baru.
     * null bila tidak ada assignment aktif.
     */
    private function activeRombel(?Student $student): ?array
    {
        if (!$student) {
            return null;
        }

        $rombel = app(StudentClassAssignmentService::class)
            ->activeAssignmentInCurrentAcademicYear($student)?->rombel;

        return $rombel ? ['id' => $rombel->id, 'name' => $rombel->name] : null;
    }

    /**
     * INTEG-ME-001 (D-08, F-06): URL endpoint terproteksi (butuh Authorization), sama dengan
     * StudentResource; BUKAN path berkas dan BUKAN URL storage publik. Segmen id = students.id
     * (bukan users.id, F-26). null bila Student belum punya foto.
     */
    private function photoUrl(?Student $student): ?string
    {
        return $student?->photo_path ? route('students.photo', ['id' => $student->id]) : null;
    }

    /**
     * FEAT-PREM-001: is_premium dan premium_until (efektif, ISO 8601 UTC atau null) lewat PremiumResolver
     * (satu-satunya aturan premium). Dibaca dari database pada setiap request, bukan dari JWT.
     */
    private function premiumFields(?Student $student): array
    {
        $status = $student ? app(PremiumResolver::class)->statusForStudent($student) : null;

        return [
            'is_premium'    => $status?->isPremium ?? false,
            'premium_until' => PremiumResolver::iso($status?->effectiveUntil),
        ];
    }
}
