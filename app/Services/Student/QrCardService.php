<?php

namespace App\Services\Student;

use App\Models\AcademicYear;
use App\Models\Rombel;
use App\Models\School;
use App\Models\Student;
use App\Services\School\TeacherScopeService;
use App\Services\User\AuditLogService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

// FEAT-QR-001 (SoT-Amendment-FEAT DF-03 s/d DF-07; Matrix v5.4 DRAF #70; addendum FEAT-QR-Cards-School bagian 1).
// POST /api/v1/rombels/{rombel_id}/qr-cards: guru menerbitkan token QR untuk semua siswa AKTIF di rombelnya yang
// BELUM PERNAH punya QR (qr_tokens.regenerated_at NULL, termasuk yang belum punya baris qr_tokens), lalu menerima
// data kartunya. Backend TIDAK membuat PDF; FE yang menggambar QR dan mencetak (DF-03).
//
// Aturan yang dijaga di sini:
//  - Satu transaksi (DF-05): kegagalan di tengah menggulung SEMUA token; tidak ada token siapa pun berubah.
//  - Audit `qr_regenerate` satu baris per siswa ditulis SETELAH commit, di luar transaksi: audit yang gagal DI DALAM
//    transaksi PostgreSQL membuat transaksi berstatus aborted, jadi atomisitas tidak boleh bergantung pada
//    try/catch audit (AuditLogService tidak pernah melempar, D-16).
//  - Penerbitan memakai QrTokenService::issueToken() (satu sumber pembuatan token dan penandatanganan payload).
//  - Baris siswa dikunci (FOR UPDATE, urut id) lalu kelayakan dibaca ULANG, supaya dua permintaan hampir
//    bersamaan tidak sama-sama menerbitkan token untuk siswa yang sama (yang kedua akan melihat regenerated_at
//    terisi dan melewatinya). Kunci dipegang sampai commit.
//  - qr_payload adalah kredensial login: tidak boleh masuk log. Tidak ada Log:: di berkas ini; jangan menambahkan.
//
// Keterbatasan yang diterima (DF-04): TIDAK idempoten. Token mentah tidak tersimpan (hanya hash), jadi panggilan
// kedua tidak bisa mengembalikan kartu yang sudah dibuat. Pemulihan per siswa lewat POST /qr-tokens/{id}/regenerate.

class QrCardService
{
    public function __construct(
        protected TeacherScopeService $teacherScope,
        protected QrTokenService $qrTokens,
        protected AuditLogService $auditLog,
    ) {}

    /**
     * @return array{data: array, meta: array{total: int, skipped_already_issued: int}}
     */
    public function issueForRombel(int $rombelId): array
    {
        $user   = auth('api')->user();
        $rombel = $this->resolveRombel($rombelId);

        // Untuk Teacher, rombel ini adalah rombel dari assignment pada Academic Year yang is_active (TeacherScopeService).
        // Untuk Super Admin (FEAT-ADMIN-001) rombel bisa dari tahun ajaran lama. Keputusan 13 Des 2026 (opsi C): syarat
        // addendum FEAT-QR-Cards-School bagian 1.2 butir 2 berlaku untuk semua pemanggil, yaitu assignment `active`
        // pada Academic Year yang is_active di sekolahnya. Rombel tahun lama: 200 dengan `cards: []`.
        [$cards, $issued, $skipped] = DB::transaction(function () use ($rombel) {
            $activeYearIds = AcademicYear::query()
                ->where('school_id', $rombel->school_id)
                ->where('is_active', true)
                ->select('id');

            $ids = Student::query()
                ->where('status', 'active')
                ->whereHas('studentClassAssignments', fn ($q) => $q
                    ->where('rombel_id', $rombel->id)
                    ->where('status', 'active')
                    ->whereIn('academic_year_id', $activeYearIds))
                ->orderBy('id')
                ->pluck('id')
                ->all();

            // Kunci dulu (urut id: tidak ada deadlock antar permintaan), BARU baca kelayakan.
            Student::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);

            $students = Student::with(['user', 'qrToken'])
                ->where('status', 'active')
                ->whereIn('id', $ids)
                ->orderBy('fullname')
                ->orderBy('id')
                ->get();

            $cards   = [];
            $issued  = [];
            $skipped = 0;

            foreach ($students as $student) {
                if ($student->qrToken !== null && $student->qrToken->regenerated_at !== null) {
                    $skipped++;
                    continue;
                }

                $cards[] = [
                    'student_id' => $student->id,
                    'fullname'   => $student->fullname,
                    'qr_payload' => $this->qrTokens->issueToken($student),
                ];
                $issued[] = $student;
            }

            return [$cards, $issued, $skipped];
        });

        // Setelah commit. Non-blocking (D-16): kartu tetap dikirim walau audit_logs gagal ditulis.
        foreach ($issued as $student) {
            $this->auditLog->record($user, 'qr_regenerate', $student->user);
        }

        $school = School::findOrFail($rombel->school_id);

        return [
            'data' => [
                // FEAT-QR-002 (keputusan 14 Des 2026, SoT-Amendment-FEAT-KARTU-02): grade_level dari model rombel yang
                // sudah dimuat (tanpa query tambahan); FE menyusun label kartu "Kelas {grade_level} · {name}".
                'rombel' => ['id' => $rombel->id, 'name' => $rombel->name, 'grade_level' => (int) $rombel->grade_level],
                'school' => [
                    'id'        => $school->id,
                    'name'      => $school->name,
                    'kecamatan' => $school->kecamatan,
                    'kabupaten' => $school->kabupaten,
                ],
                'cards'  => $cards,
            ],
            'meta' => [
                'total'                  => count($cards),
                'skipped_already_issued' => $skipped,
            ],
        ];
    }

    /**
     * Pola HabitRecapService::resolveRombel() / HabitGuideService::resolveRombel() (D-11, F-14).
     * Profil Teacher inactive -> 403 untuk SEMUA rombel. Rombel tidak ada ATAU milik sekolah lain -> 404 (pesan
     * sama, anti-enumerasi). Rombel lain di sekolah yang sama (bukan own active rombel) -> 403.
     * Scope Teacher HANYA dari TeacherScopeService::activeAssignment().
     */
    protected function resolveRombel(int $rombelId): Rombel
    {
        $user = auth('api')->user();

        // FEAT-ADMIN-001 (DS-03): Super Admin global; rombel tidak ada: 404. Rombel tahun ajaran lama tetap ditemukan
        // di sini; syarat Academic Year aktif ditegakkan pada penentuan siswa di issueForRombel() (keputusan 13 Des 2026).
        if ($user->role === 'super_admin') {
            $rombel = Rombel::find($rombelId);

            if (!$rombel) {
                throw new HttpException(404, 'Rombel tidak ditemukan');
            }

            return $rombel;
        }

        $teacher = $user->teacher()->where('status', 'active')->first();

        if (!$teacher) {
            throw new HttpException(403, 'Profil Teacher tidak aktif atau tidak ditemukan');
        }

        $rombel = Rombel::where('id', $rombelId)->where('school_id', $teacher->school_id)->first();

        if (!$rombel) {
            throw new HttpException(404, 'Rombel tidak ditemukan');
        }

        $assignment = $this->teacherScope->activeAssignment($user);

        if (!$assignment || (int) $assignment->rombel_id !== (int) $rombel->id) {
            throw new HttpException(403, 'Rombel ini di luar own active rombel Anda');
        }

        return $rombel;
    }
}
