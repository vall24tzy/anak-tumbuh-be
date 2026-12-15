<?php

namespace Tests\Feature\Premium;

use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\StudentClassAssignment;
use App\Services\Premium\PremiumResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PREM-002 (addendum Premium bagian 1 dan 6; errata DB bagian 3): wherePremium() (varian SQL, dipakai ranking)
// harus memberi hasil SAMA dengan evaluate() (varian PHP) pada semua kasus. Aturan premium hanya satu; dua bentuk
// implementasinya dikunci kesetaraannya di sini.
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP; jalankan php artisan test lalu laporkan hasilnya.

class PremiumResolverSqlTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers;

    /** @return int[] id siswa yang lolos saringan SQL, terurut. */
    private function sqlPremiumIds(): array
    {
        $query = DB::table('students');
        app(PremiumResolver::class)->wherePremium($query, 'students', $this->t());

        return $query->orderBy('students.id')->pluck('students.id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return int[] id siswa premium menurut varian PHP (statusForStudents), terurut. */
    private function phpPremiumIds(): array
    {
        $ids = Student::orderBy('id')->pluck('id')->all();
        $map = app(PremiumResolver::class)->statusForStudents($ids, $this->t());

        return array_values(array_filter($ids, fn ($id) => isset($map[$id]) && $map[$id]->isPremium));
    }

    /** @test */
    public function varian_sql_sama_dengan_varian_php_pada_delapan_kombinasi_dan_kasus_tepi(): void
    {
        $t = $this->t();
        $n = 0;
        $expectedPremium = [];

        // 8 kombinasi (siswa, rombel, sekolah): tiap kombinasi punya sekolah, rombel, dan siswa sendiri.
        for ($mask = 0; $mask < 8; $mask++) {
            $school = $this->fxSchool("SD Kombinasi {$mask}");
            $year = $this->fxAcademicYear($school);
            $rombel = $this->fxRombel($school, $year, 'VII-A');
            $student = $this->extraStudent($school, sprintf('51%08d', ++$n), $rombel);

            $this->setUntil('students', $student->id, ($mask & 1) ? $t->addDays(10) : null);
            $this->setUntil('rombels', $rombel->id, ($mask & 2) ? $t->addDays(30) : null);
            $this->setUntil('schools', $school->id, ($mask & 4) ? $t->addDays(20) : null);

            if ($mask > 0) {
                $expectedPremium[] = $student->id;
            }
        }

        // Kasus tepi pada satu sekolah.
        $school = $this->fxSchool('SD Tepi');
        $year = $this->fxAcademicYear($school);
        $rombel = $this->fxRombel($school, $year, 'VII-A');
        $oldYear = AcademicYear::create([
            'school_id' => $school->id, 'name' => '2025/2026',
            'start_date' => '2025-07-01', 'end_date' => '2026-06-30', 'is_active' => false,
        ]);
        $oldRombel = $this->fxRombel($school, $oldYear, 'VI-A');
        $this->setUntil('rombels', $rombel->id, $t->addDays(30)); // rombel tahun aktif PREMIUM

        $tepi = [];

        $tepi['tepat_T'] = $this->extraStudent($school, sprintf('52%08d', ++$n));          // tanpa assignment
        $this->setUntil('students', $tepi['tepat_T']->id, $t);                             // == T: tidak aktif

        $tepi['T_plus_1'] = $this->extraStudent($school, sprintf('52%08d', ++$n));
        $this->setUntil('students', $tepi['T_plus_1']->id, $t->addSecond());              // aktif
        $expectedPremium[] = $tepi['T_plus_1']->id;

        $tepi['kedaluwarsa'] = $this->extraStudent($school, sprintf('52%08d', ++$n));
        $this->setUntil('students', $tepi['kedaluwarsa']->id, $t->subDay());               // lewat

        $tepi['tanpa_assignment'] = $this->extraStudent($school, sprintf('52%08d', ++$n)); // rombel premium tidak terbaca

        $tepi['assignment_ended'] = $this->extraStudent($school, sprintf('52%08d', ++$n), $rombel);
        StudentClassAssignment::where('student_id', $tepi['assignment_ended']->id)->update(['status' => 'ended']);

        $tepi['rombel_tahun_lama'] = $this->extraStudent($school, sprintf('52%08d', ++$n), $oldRombel);
        $this->setUntil('rombels', $oldRombel->id, $t->addDays(30));                       // tahun tidak aktif

        $tepi['di_rombel_premium'] = $this->extraStudent($school, sprintf('52%08d', ++$n), $rombel);
        $expectedPremium[] = $tepi['di_rombel_premium']->id;

        // Premium sekolah lain tidak bocor.
        $other = $this->fxSchool('SD Lain');
        $this->setUntil('schools', $other->id, $t->addDays(30));
        $tepi['sekolah_biasa'] = $this->extraStudent($school, sprintf('52%08d', ++$n));

        $sql = $this->sqlPremiumIds();
        $php = $this->phpPremiumIds();

        $this->assertSame($php, $sql, 'varian SQL dan PHP harus sama persis');

        sort($expectedPremium);
        $this->assertSame($expectedPremium, $sql, 'dan sama dengan hasil yang diharapkan secara manual');

        foreach (['tepat_T', 'kedaluwarsa', 'tanpa_assignment', 'assignment_ended', 'rombel_tahun_lama', 'sekolah_biasa'] as $key) {
            $this->assertNotContains($tepi[$key]->id, $sql, $key);
        }
    }

    /** @test */
    public function pindah_rombel_dua_tahun_dan_semua_null_sama_dengan_php(): void
    {
        $t = $this->t();
        $school = $this->fxSchool('SD Pindah');
        $year = $this->fxAcademicYear($school);
        $oldYear = AcademicYear::create([
            'school_id' => $school->id, 'name' => '2025/2026',
            'start_date' => '2025-07-01', 'end_date' => '2026-06-30', 'is_active' => false,
        ]);

        $premA = $this->fxRombel($school, $year, 'VII-A');        // premium
        $nonB = $this->fxRombel($school, $year, 'VII-B');         // tidak premium
        $premC = $this->fxRombel($school, $year, 'VII-C');        // premium
        $nonD = $this->fxRombel($school, $year, 'VII-D');         // tidak premium
        $oldPrem = $this->fxRombel($school, $oldYear, 'VI-A');    // premium, tahun TIDAK aktif
        $oldNon = $this->fxRombel($school, $oldYear, 'VI-B');     // tidak premium, tahun TIDAK aktif

        foreach ([$premA, $premC, $oldPrem] as $r) {
            $this->setUntil('rombels', $r->id, $t->addDays(30));
        }

        // S1: pindah dari rombel premium (assignment ended) ke rombel non-premium -> TIDAK premium.
        $s1 = $this->extraStudent($school, sprintf('53%08d', 1), $premA);
        StudentClassAssignment::where('student_id', $s1->id)->update(['status' => 'ended']);
        $this->fxStudentAssignment($s1, $nonB);

        // S2: pindah dari rombel non-premium ke rombel premium -> premium.
        $s2 = $this->extraStudent($school, sprintf('53%08d', 2), $nonD);
        StudentClassAssignment::where('student_id', $s2->id)->update(['status' => 'ended']);
        $this->fxStudentAssignment($s2, $premC);

        // S3: assignment aktif di rombel premium TAHUN LAMA dan di rombel non-premium tahun aktif -> TIDAK premium.
        $s3 = $this->extraStudent($school, sprintf('53%08d', 3), $oldPrem);
        $this->fxStudentAssignment($s3, $nonB);

        // S4: assignment aktif di rombel premium tahun aktif dan di rombel non-premium tahun lama -> premium.
        $s4 = $this->extraStudent($school, sprintf('53%08d', 4), $premA);
        $this->fxStudentAssignment($s4, $oldNon);

        // S5: semua tingkat NULL, ada assignment aktif -> TIDAK premium.
        $s5 = $this->extraStudent($school, sprintf('53%08d', 5), $nonB);

        $sql = $this->sqlPremiumIds();

        $this->assertSame($this->phpPremiumIds(), $sql, 'varian SQL dan PHP harus sama persis');
        $this->assertSame([$s2->id, $s4->id], $sql);
        $this->assertNotContains($s1->id, $sql);
        $this->assertNotContains($s3->id, $sql);
        $this->assertNotContains($s5->id, $sql);
    }

    /** @test */
    public function nama_tabel_siswa_yang_tidak_valid_ditolak(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(PremiumResolver::class)->wherePremium(DB::table('students'), 'students; DROP TABLE students');
    }
}
