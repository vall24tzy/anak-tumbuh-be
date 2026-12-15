<?php

namespace App\Services\Premium;

use App\Exceptions\ApiException;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Rombel;
use App\Models\School;
use App\Models\Student;
use App\Services\User\AuditLogService;
use App\Traits\PaginatesResults;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * FEAT-PREM-001 (DF-08, DF-09, K-1..K-4; addendum FEAT-Premium bagian 3 dan 5). Mengatur premium_until pada tiga
 * tingkat. HANYA Super Admin (Matrix #72, #74; guard ganda di sini selain middleware, pola SchoolService).
 *
 * Penetapan nilai ABSOLUT (set), bukan penambahan durasi. premium_until bukan $fillable; ditulis lewat query langsung
 * di service ini saja (addendum bagian 3.6). Audit hanya bila nilai benar-benar berubah ("sama" = instan UTC
 * identik pada resolusi detik), ditulis SETELAH transaksi commit (audit gagal di dalam transaksi PostgreSQL membuat
 * transaksi aborted, FEAT-DOC-001 butir 7.1), non-blocking (D-16).
 */
class PremiumService
{
    use PaginatesResults;

    public function __construct(
        protected PremiumResolver $resolver,
        protected AuditLogService $auditLog,
    ) {}

    protected function superAdmin()
    {
        $user = auth('api')->user();

        if (!$user || $user->role !== 'super_admin') {
            throw new HttpException(403, 'Hanya Super Admin yang boleh mengatur premium');
        }

        return $user;
    }

    /** "Sama" = kedua kosong, atau instan UTC identik. $stored = nilai mentah kolom (string UTC atau null). */
    protected function differs(?string $stored, ?CarbonImmutable $new): bool
    {
        $old = PremiumResolver::parseUtc($stored);

        if ($old === null || $new === null) {
            return $old !== $new;
        }

        return !$old->equalTo($new);
    }

    /** PATCH /students/{id}/premium (Matrix #72). */
    public function setForStudent(int $id, ?CarbonImmutable $until): array
    {
        $actor = $this->superAdmin();

        [$student, $changed] = DB::transaction(function () use ($id, $until) {
            $student = Student::with('user')->whereKey($id)->lockForUpdate()->first();

            if (!$student) {
                throw new HttpException(404, 'Siswa tidak ditemukan');
            }

            $changed = $this->differs($student->getRawOriginal('premium_until'), $until);

            if ($changed) {
                Student::whereKey($id)->update(['premium_until' => PremiumResolver::toDb($until)]);
            }

            return [$student, $changed];
        });

        if ($changed) {
            $this->auditLog->record($actor, 'student_premium_update', $student->user, AuditLog::ENTITY_STUDENT, $student->id);
        }

        $status = $this->resolver->statusForStudent($student->id);

        return [
            'student_id'              => $student->id,
            'premium_until'           => PremiumResolver::iso($until),
            'is_premium'              => $status->isPremium,
            'effective_premium_until' => PremiumResolver::iso($status->effectiveUntil),
        ];
    }

    /** PATCH /rombels/{id}/premium (Matrix #72). */
    public function setForRombel(int $id, ?CarbonImmutable $until): array
    {
        $actor = $this->superAdmin();

        $changed = DB::transaction(function () use ($id, $until) {
            $rombel = Rombel::whereKey($id)->lockForUpdate()->first();

            if (!$rombel) {
                throw new HttpException(404, 'Rombel tidak ditemukan');
            }

            $changed = $this->differs($rombel->getRawOriginal('premium_until'), $until);

            if ($changed) {
                Rombel::whereKey($id)->update(['premium_until' => PremiumResolver::toDb($until)]);
            }

            return $changed;
        });

        if ($changed) {
            $this->auditLog->record($actor, 'rombel_premium_update', null, AuditLog::ENTITY_ROMBEL, $id);
        }

        return ['rombel_id' => $id, 'premium_until' => PremiumResolver::iso($until)];
    }

    /** PATCH /schools/{id}/premium (Matrix #72). */
    public function setForSchool(int $id, ?CarbonImmutable $until): array
    {
        $actor = $this->superAdmin();

        $changed = DB::transaction(function () use ($id, $until) {
            $school = School::whereKey($id)->lockForUpdate()->first();

            if (!$school) {
                throw new HttpException(404, 'Sekolah tidak ditemukan');
            }

            $changed = $this->differs($school->getRawOriginal('premium_until'), $until);

            if ($changed) {
                School::whereKey($id)->update(['premium_until' => PremiumResolver::toDb($until)]);
            }

            return $changed;
        });

        if ($changed) {
            $this->auditLog->record($actor, 'school_premium_update', null, AuditLog::ENTITY_SCHOOL, $id);
        }

        return ['school_id' => $id, 'premium_until' => PremiumResolver::iso($until)];
    }

    /**
     * POST /students/premium/bulk (Matrix #72). ATOMIK: id yang tidak ada -> 422 validation_failed dengan
     * details[].field = "student_ids.N", reason = "not_found", tanpa efek parsial (pengecekan sebelum tulis, di dalam
     * transaksi yang sama). Audit satu baris per siswa yang nilainya BERUBAH; yang sama dihitung `unchanged`.
     *
     * @param  int[]  $ids  unik, 1..200 (divalidasi BulkPremiumRequest)
     */
    public function bulkForStudents(array $ids, ?CarbonImmutable $until): array
    {
        $actor = $this->superAdmin();

        $changedStudents = [];
        $unchanged = 0;

        DB::transaction(function () use ($ids, $until, &$changedStudents, &$unchanged) {
            $students = Student::with('user')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $missing = [];

            foreach ($ids as $index => $id) {
                if (!$students->has($id)) {
                    $missing[] = [
                        'field'   => "student_ids.{$index}",
                        'reason'  => 'not_found',
                        'message' => 'Siswa tidak ditemukan',
                    ];
                }
            }

            if ($missing !== []) {
                throw new ApiException('validation_failed', 422, 'Siswa tidak ditemukan', $missing);
            }

            // Urutan audit mengikuti urutan id pada request.
            foreach ($ids as $id) {
                $student = $students[$id];

                if ($this->differs($student->getRawOriginal('premium_until'), $until)) {
                    $changedStudents[] = $student;
                } else {
                    $unchanged++;
                }
            }

            if ($changedStudents !== []) {
                Student::whereIn('id', array_map(fn (Student $s) => $s->id, $changedStudents))
                    ->update(['premium_until' => PremiumResolver::toDb($until)]);
            }
        });

        foreach ($changedStudents as $student) {
            $this->auditLog->record($actor, 'student_premium_update', $student->user, AuditLog::ENTITY_STUDENT, $student->id);
        }

        return ['updated' => count($changedStudents), 'unchanged' => $unchanged];
    }

    /**
     * GET /schools/{school_id}/rombels (Matrix #74, baca saja; sempit; Matrix #16 TIDAK berubah). `academic_year_id`
     * opsional, bawaan = tahun ajaran AKTIF sekolah itu; sekolah tanpa tahun ajaran aktif -> daftar kosong.
     * Urutan: grade_level ASC, name ASC, id ASC. Sekolah tidak ada -> 404.
     */
    public function rombelsOfSchool(int $schoolId, array $params = []): LengthAwarePaginator
    {
        $this->superAdmin();

        if (!School::whereKey($schoolId)->exists()) {
            throw new HttpException(404, 'Sekolah tidak ditemukan');
        }

        $yearId = isset($params['academic_year_id'])
            ? (int) $params['academic_year_id']
            : AcademicYear::where('school_id', $schoolId)->where('is_active', true)->value('id');

        $query = Rombel::query();

        if ($yearId === null) {
            $query->whereRaw('1 = 0');
        } else {
            // Kedua syarat: tahun ajaran milik sekolah lain tidak membocorkan rombel sekolah lain (hasil kosong).
            $query->where('school_id', $schoolId)->where('academic_year_id', $yearId);
        }

        $query->orderBy('grade_level')->orderBy('name');

        $page = $this->paginateQuery($query, $params); // tie-breaker id ASC ditambah helper

        // FEAT-ADMIN-003 (DS-06): wali_kelas, student_count, qr_pending_count. Dua query agregat untuk SELURUH halaman
        // (jumlah query tidak bergantung pada jumlah baris); hanya baca.
        $rombelIds = $page->getCollection()->pluck('id')->all();

        if ($rombelIds !== []) {
            // student_count: semua siswa dengan assignment active di rombel itu, apa pun status siswanya.
            // qr_pending_count: bagian darinya yang students.status = active, belum pernah punya QR
            // (qr_tokens.regenerated_at null; tanpa baris qr_tokens juga dihitung belum pernah), DAN assignment-nya
            // berada pada Academic Year yang is_active di sekolahnya (keputusan 13 Des 2026, opsi C; addendum
            // FEAT-QR-Cards-School bagian 1.2 butir 2): kelayakan yang sama dengan POST /rombels/{id}/qr-cards.
            // Rombel tahun ajaran lama: qr_pending_count 0 (student_count tidak berubah). students, qr_tokens, dan
            // academic_years satu baris per kunci join, jadi tidak ada duplikasi.
            $counts = DB::table('student_class_assignments as sca')
                ->join('students as s', 's.id', '=', 'sca.student_id')
                ->leftJoin('qr_tokens as q', 'q.student_id', '=', 's.id')
                ->leftJoin('academic_years as ay', function ($join) {
                    $join->on('ay.id', '=', 'sca.academic_year_id')
                        ->on('ay.school_id', '=', 'sca.school_id')
                        ->where('ay.is_active', true);
                })
                ->whereIn('sca.rombel_id', $rombelIds)
                ->where('sca.status', 'active')
                ->groupBy('sca.rombel_id')
                ->selectRaw("sca.rombel_id, COUNT(*) AS student_count, COUNT(CASE WHEN s.status = 'active' AND q.regenerated_at IS NULL AND ay.id IS NOT NULL THEN 1 END) AS qr_pending_count")
                ->get()
                ->keyBy('rombel_id');

            $wali = DB::table('teacher_class_assignments as tca')
                ->join('teachers as t', 't.id', '=', 'tca.teacher_id')
                ->whereIn('tca.rombel_id', $rombelIds)
                ->where('tca.is_active', true)
                ->orderBy('t.fullname')
                ->orderBy('t.id')
                ->get(['tca.rombel_id', 't.id', 't.fullname'])
                ->groupBy('rombel_id');

            foreach ($page->getCollection() as $rombel) {
                $rombel->setAttribute('student_count', (int) ($counts[$rombel->id]->student_count ?? 0));
                $rombel->setAttribute('qr_pending_count', (int) ($counts[$rombel->id]->qr_pending_count ?? 0));
                $rombel->setAttribute('wali_kelas', ($wali[$rombel->id] ?? collect())
                    ->map(fn ($t) => ['id' => $t->id, 'name' => $t->fullname])->values()->all());
            }
        }

        return $page;
    }
}
