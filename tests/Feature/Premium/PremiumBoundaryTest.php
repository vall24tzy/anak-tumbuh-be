<?php

namespace Tests\Feature\Premium;

use App\Models\Student;
use App\Models\StudentClassAssignment;
use App\Services\Premium\PremiumResolver;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PREM-002 (pemeriksaan pembanding 13 Des 2026): mengunci batas waktu `premium_until` pada TIGA tingkat (siswa,
// rombel, sekolah) dan pada TIGA bentuk aturan yang sama: evaluate() lewat statusForStudents() (PHP), wherePremium()
// (EXISTS) dan wherePremiumInRanking() (opsi C). Aktif = STRICT lebih besar dari T. Offset yang diuji: T - 1 hari,
// T - 1 detik, tepat T, dan T + 1 detik. Menutup celah catatan lama: rombel == T dan sekolah T - 1 hari belum ada di
// PremiumResolverSqlTest. Tidak mengubah test yang ada.
//
// STATUS EKSEKUSI: dijalankan di sandbox (PHP 8.3.6, PostgreSQL 16) hanya sebagai pembanding; hasil lokal (PHP 8.3.30)
// belum ada.

class PremiumBoundaryTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
    }

    /** @return array<string, array{int, bool}> offset detik terhadap T dan apakah harus premium */
    private function offsets(): array
    {
        return [
            'T - 1 hari'   => [-86400, false],
            'T - 1 detik'  => [-1, false],
            'tepat T'      => [0, false],
            'T + 1 detik'  => [1, true],
        ];
    }

    /**
     * Satu sekolah, rombel, dan siswa baru (assignment aktif) per kasus, supaya premium sekolah/rombel satu kasus
     * tidak bocor ke kasus lain.
     *
     * @return array{student: Student, rombel: \App\Models\Rombel, school: \App\Models\School, year: \App\Models\AcademicYear}
     */
    private function fresh(): array
    {
        $i = ++$this->n;
        $school = $this->fxSchool("SD Batas {$i}");
        $year = $this->fxAcademicYear($school);
        $rombel = $this->fxRombel($school, $year, 'VII-A');
        $student = $this->extraStudent($school, sprintf('55%08d', $i), $rombel);

        return compact('student', 'rombel', 'school', 'year');
    }

    private function viaPhp(Student $student): \App\Services\Premium\PremiumStatus
    {
        return app(PremiumResolver::class)->statusForStudents([$student->id], $this->t())[$student->id];
    }

    private function viaExists(Student $student): bool
    {
        $query = DB::table('students')->where('students.id', $student->id);
        app(PremiumResolver::class)->wherePremium($query, 'students', $this->t());

        return $query->exists();
    }

    private function viaRanking(array $f): bool
    {
        $query = StudentClassAssignment::query()
            ->join('students', 'students.id', '=', 'student_class_assignments.student_id')
            ->join('rombels', 'rombels.id', '=', 'student_class_assignments.rombel_id')
            ->where('student_class_assignments.status', 'active')
            ->where('students.id', $f['student']->id);
        app(PremiumResolver::class)->wherePremiumInRanking($query, $f['school']->id, $f['year']->id, at: $this->t());

        return $query->exists();
    }

    /** Ketiga bentuk aturan harus sama, dan sama dengan $expected; $effective = premium_until efektif yang diharapkan. */
    private function assertAll(array $f, bool $expected, ?CarbonImmutable $effective, string $message): void
    {
        $status = $this->viaPhp($f['student']);

        $this->assertSame($expected, $status->isPremium, "{$message}: aturan PHP (statusForStudents)");
        $this->assertSame(
            PremiumResolver::iso($effective),
            PremiumResolver::iso($status->effectiveUntil),
            "{$message}: premium_until efektif",
        );
        $this->assertSame($expected, $this->viaExists($f['student']), "{$message}: wherePremium (EXISTS)");
        $this->assertSame($expected, $this->viaRanking($f), "{$message}: wherePremiumInRanking (opsi C)");
    }

    /** @test */
    public function batas_waktu_tingkat_siswa(): void
    {
        foreach ($this->offsets() as $label => [$seconds, $premium]) {
            $f = $this->fresh();
            $until = $this->t()->addSeconds($seconds);
            $this->setUntil('students', $f['student']->id, $until);

            $this->assertAll($f, $premium, $premium ? $until : null, "siswa {$label}");
        }
    }

    /** @test */
    public function batas_waktu_tingkat_rombel(): void
    {
        foreach ($this->offsets() as $label => [$seconds, $premium]) {
            $f = $this->fresh();
            $until = $this->t()->addSeconds($seconds);
            $this->setUntil('rombels', $f['rombel']->id, $until);

            $this->assertAll($f, $premium, $premium ? $until : null, "rombel {$label}");
        }
    }

    /** @test */
    public function batas_waktu_tingkat_sekolah(): void
    {
        foreach ($this->offsets() as $label => [$seconds, $premium]) {
            $f = $this->fresh();
            $until = $this->t()->addSeconds($seconds);
            $this->setUntil('schools', $f['school']->id, $until);

            $this->assertAll($f, $premium, $premium ? $until : null, "sekolah {$label}");
        }
    }

    /** @test */
    public function tingkat_di_batas_tidak_mematikan_tingkat_lain_yang_aktif_dan_semuanya_di_batas_tidak_premium(): void
    {
        $t = $this->t();

        // Siswa tepat T, rombel T - 1 detik, sekolah T + 1 detik: premium dari sekolah saja.
        $f = $this->fresh();
        $this->setUntil('students', $f['student']->id, $t);
        $this->setUntil('rombels', $f['rombel']->id, $t->subSecond());
        $this->setUntil('schools', $f['school']->id, $t->addSecond());
        $this->assertAll($f, true, $t->addSecond(), 'siswa == T, rombel T-1, sekolah T+1');

        // Siswa T + 1 detik, rombel tepat T, sekolah T - 1 hari: premium dari siswa saja.
        $f = $this->fresh();
        $this->setUntil('students', $f['student']->id, $t->addSecond());
        $this->setUntil('rombels', $f['rombel']->id, $t);
        $this->setUntil('schools', $f['school']->id, $t->subDay());
        $this->assertAll($f, true, $t->addSecond(), 'siswa T+1, rombel == T, sekolah T-1 hari');

        // Ketiganya tepat T, atau T - 1 detik: tidak premium.
        foreach ([$t, $t->subSecond()] as $until) {
            $f = $this->fresh();
            $this->setUntil('students', $f['student']->id, $until);
            $this->setUntil('rombels', $f['rombel']->id, $until);
            $this->setUntil('schools', $f['school']->id, $until);
            $this->assertAll($f, false, null, 'ketiga tingkat di ' . PremiumResolver::iso($until));
        }
    }
}
