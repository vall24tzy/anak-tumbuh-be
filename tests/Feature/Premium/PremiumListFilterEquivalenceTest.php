<?php

namespace Tests\Feature\Premium;

use App\Models\AcademicYear;
use App\Models\Rombel;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\Premium\PremiumResolver;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

/**
 * FEAT-ADMIN-004: GET /students?premium=active|inactive (predikat SQL) HARUS sama dengan PremiumResolver::evaluate()
 * untuk setiap siswa. Grid: {null, T-1 detik, tepat T, T+1 detik} pada tingkat siswa, rombel, dan sekolah, ditambah
 * siswa tanpa assignment, assignment `active` hanya di tahun ajaran tidak aktif, assignment `ended`, dan siswa dengan
 * assignment di dua tahun ajaran.
 */
class PremiumListFilterEquivalenceTest extends TestCase
{
    use PremiumTestHelpers;
    use RefreshDatabase;

    private int $nisn = 500000;

    private User $sa;

    /** @var array<int, array{label: string, student: ?CarbonImmutable, rombel: ?CarbonImmutable, school: ?CarbonImmutable}> */
    private array $cases = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->sa = $this->fxSuperAdmin();
        $this->seedGrid();
    }

    /** @test */
    public function filter_premium_sama_dengan_evaluate_pada_seluruh_grid(): void
    {
        $this->assertEquivalence($this->t());
    }

    /** @test */
    public function batas_waktu_tetap_sama_saat_t_memuat_pecahan_detik(): void
    {
        // T = 03:00:00.500000: nilai "tepat T" pada grid kini sudah lewat, T+1 detik masih aktif.
        $t = $this->t()->addMicroseconds(500000);
        $this->travelTo(Carbon::instance($t));

        $this->assertEquivalence($t);
    }

    private function assertEquivalence(CarbonImmutable $t): void
    {
        $resolver = app(PremiumResolver::class);
        $expected = ['active' => [], 'inactive' => []];

        // Harapan dihitung dari nilai fixture lewat evaluate(), tidak lewat join SQL mana pun.
        foreach ($this->cases as $id => $c) {
            $premium = $resolver->evaluate($c['student'], $c['rombel'], $c['school'], $t)->isPremium;
            $expected[$premium ? 'active' : 'inactive'][] = $id;
        }

        $this->assertNotEmpty($expected['active']);
        $this->assertNotEmpty($expected['inactive']);

        // Jalur baca yang sudah ada (statusForStudents) harus sepakat dengan harapan yang sama.
        foreach ($resolver->statusForStudents(array_keys($this->cases)) as $id => $status) {
            $this->assertSame(in_array($id, $expected['active'], true), $status->isPremium, $this->cases[$id]['label']);
        }

        $got = [];

        foreach (['active', 'inactive'] as $filter) {
            $got[$filter] = $this->allIds($filter);
            sort($expected[$filter]);

            $this->assertSame(
                $expected[$filter],
                $got[$filter],
                "premium={$filter}; selisih: " . implode(' | ', array_map(
                    fn (int $id) => $this->cases[$id]['label'],
                    [...array_diff($expected[$filter], $got[$filter]), ...array_diff($got[$filter], $expected[$filter])],
                )),
            );
        }

        $this->assertSame([], array_values(array_intersect($got['active'], $got['inactive'])));
        $this->assertSame(Student::count(), count($got['active']) + count($got['inactive']));
    }

    /** Semua id dari seluruh halaman (per_page 100), urutan sesuai respons. */
    private function allIds(string $premium): array
    {
        $ids = [];
        $page = 1;

        do {
            $r = $this->api('GET', "/api/v1/students?premium={$premium}&per_page=100&page={$page}", $this->sa)
                ->assertOk();

            foreach ($r->json('data') as $row) {
                $ids[] = $row['id'];
                $this->assertSame($premium === 'active', $row['is_premium'], $this->cases[$row['id']]['label']);
            }

            $total = $r->json('meta.total');
            $totalPages = $r->json('meta.total_pages');
        } while ($page++ < $totalPages);

        $this->assertCount($total, $ids, 'meta.total mengikuti filter');

        return $ids;
    }

    private function seedGrid(): void
    {
        $t = $this->t();
        $values = ['null' => null, 'T-1' => $t->subSecond(), 'T' => $t, 'T+1' => $t->addSecond()];
        $future = $t->addSecond();

        foreach ($values as $schoolLabel => $schoolUntil) {
            $school = $this->fxSchool("Sekolah {$schoolLabel}");
            $this->setUntil('schools', $school->id, $schoolUntil);
            $year = $this->fxAcademicYear($school);
            $oldYear = $this->inactiveYear($school);

            $premiumOldRombel = $this->rombel($school, $oldYear, 'LAMA', $future);
            $premiumEndedRombel = $this->rombel($school, $year, 'SELESAI', $future);
            $plainRombel = $this->rombel($school, $year, 'BIASA', null);
            $rombels = [];

            foreach ($values as $rombelLabel => $rombelUntil) {
                $rombels[$rombelLabel] = $this->rombel($school, $year, "R {$rombelLabel}", $rombelUntil);
            }

            foreach ($values as $studentLabel => $studentUntil) {
                $label = "sekolah={$schoolLabel} siswa={$studentLabel}";

                foreach ($values as $rombelLabel => $rombelUntil) {
                    $s = $this->student($school, "{$label} rombel={$rombelLabel}", $studentUntil, $rombelUntil, $schoolUntil);
                    $this->fxStudentAssignment($s, $rombels[$rombelLabel]);
                }

                // Tingkat rombel harus diabaikan pada tiga kelompok berikut.
                $this->student($school, "{$label} tanpa assignment", $studentUntil, null, $schoolUntil);

                $s = $this->student($school, "{$label} hanya tahun tidak aktif", $studentUntil, null, $schoolUntil);
                $this->fxStudentAssignment($s, $premiumOldRombel);

                $s = $this->student($school, "{$label} assignment ended", $studentUntil, null, $schoolUntil);
                $this->fxStudentAssignment($s, $premiumEndedRombel)->update(['status' => 'ended']);

                // Dua tahun ajaran: hanya rombel tahun AKTIF yang dinilai.
                $s = $this->student($school, "{$label} dua tahun", $studentUntil, null, $schoolUntil);
                $this->fxStudentAssignment($s, $premiumOldRombel);
                $this->fxStudentAssignment($s, $plainRombel);
            }
        }
    }

    private function inactiveYear(School $school): AcademicYear
    {
        return AcademicYear::create([
            'school_id' => $school->id, 'name' => '2025/2026',
            'start_date' => '2025-07-01', 'end_date' => '2026-06-30', 'is_active' => false,
        ]);
    }

    private function rombel(School $school, AcademicYear $year, string $name, ?CarbonImmutable $until): Rombel
    {
        $rombel = $this->fxRombel($school, $year, $name);
        $this->setUntil('rombels', $rombel->id, $until);

        return $rombel;
    }

    private function student(
        School $school,
        string $label,
        ?CarbonImmutable $student,
        ?CarbonImmutable $rombel,
        ?CarbonImmutable $schoolUntil,
    ): Student {
        $model = $this->fxStudent($school, (string) $this->nisn++)->student;
        $this->setUntil('students', $model->id, $student);
        $this->cases[$model->id] = ['label' => $label, 'student' => $student, 'rombel' => $rombel, 'school' => $schoolUntil];

        return $model;
    }
}
