<?php

namespace Tests\Concerns;

use App\Models\Rombel;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\Premium\PremiumResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fixture bersama test FEAT-PREM-001. Waktu DIBEKUKAN pada FROZEN_NOW supaya nilai premium_until di test tidak
 * kedaluwarsa seiring waktu nyata. Semua nilai waktu di test ditulis dalam UTC.
 */
trait PremiumTestHelpers
{
    use CreatesSchoolFixtures;

    protected const FROZEN_NOW = '2026-12-10 03:00:00';

    protected function freezeNow(): void
    {
        $this->travelTo(Carbon::parse(self::FROZEN_NOW, 'UTC'));
    }

    protected function t(): CarbonImmutable
    {
        return CarbonImmutable::parse(self::FROZEN_NOW, 'UTC');
    }

    /**
     * Satu sekolah, tahun ajaran aktif, rombel VII-A, Super Admin, Headmaster, Teacher (assignment aktif di VII-A),
     * dan satu Student (assignment aktif di VII-A).
     *
     * @return array{school: School, year: \App\Models\AcademicYear, rombel: Rombel, sa: User, hm: User, teacher: User, studentUser: User, student: Student}
     */
    protected function world(): array
    {
        $school = $this->fxSchool('SD Premium');
        $year = $this->fxAcademicYear($school);
        $rombel = $this->fxRombel($school, $year, 'VII-A');

        $sa = $this->fxSuperAdmin();
        $hm = $this->fxHeadmaster($school, '9001');
        $teacher = $this->fxTeacher($school, '9002');
        $this->fxTeacherAssignment($teacher->teacher, $rombel);

        $studentUser = $this->fxStudent($school, '3001');
        $student = $studentUser->student;
        $this->fxStudentAssignment($student, $rombel);

        return compact('school', 'year', 'rombel', 'sa', 'hm', 'teacher', 'studentUser', 'student');
    }

    /** Student tambahan di sekolah yang sama (tanpa assignment kecuali $rombel diberikan). */
    protected function extraStudent(School $school, string $nisn, ?Rombel $rombel = null): Student
    {
        $student = $this->fxStudent($school, $nisn)->student;

        if ($rombel) {
            $this->fxStudentAssignment($student, $rombel);
        }

        return $student;
    }

    /** Tulis premium_until langsung (kolom bukan $fillable). $value: CarbonImmutable, string UTC `Y-m-d H:i:s`, atau null. */
    protected function setUntil(string $table, int $id, CarbonImmutable|string|null $value): void
    {
        DB::table($table)->where('id', $id)->update([
            'premium_until' => $value instanceof CarbonImmutable ? PremiumResolver::toDb($value) : $value,
        ]);
    }

    protected function rawUntil(string $table, int $id): ?string
    {
        return DB::table($table)->where('id', $id)->value('premium_until');
    }

    /**
     * Request JSON dengan token user (atau tanpa token bila $user null). Guard JWT di-reset dulu: tanpa itu,
     * guard yang sudah ter-login oleh fxToken() sebelumnya tetap "mengenali" pemanggil walau header kosong.
     */
    protected function api(string $method, string $uri, ?User $user = null, array $body = [])
    {
        $this->app['auth']->forgetGuards();

        // User dimuat ULANG dari database pada tiap panggilan, seperti request nyata. Instance User yang dipakai
        // berulang membawa relasi `student` yang sudah ter-cache (mis. dari world()), sehingga `poin` yang diubah lewat
        // DB atau lewat request lain terbaca basi (0, 35) pada request berikutnya di proses test yang sama.
        $fresh = $user ? User::query()->findOrFail($user->id) : null;

        $headers = $fresh ? ['Authorization' => 'Bearer ' . $this->fxToken($fresh)] : [];

        return $this->json($method, $uri, $body, $headers);
    }
}
