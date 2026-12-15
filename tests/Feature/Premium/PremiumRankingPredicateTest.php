<?php

namespace Tests\Feature\Premium;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\StudentClassAssignment;
use App\Services\Premium\PremiumResolver;
use Database\Seeders\GamificationLevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PREM-002 opsi C (keputusan Pemilik, 5 Des 2026): predikat premium KHUSUS RANKING (wherePremiumInRanking) harus
// memberi hasil SAMA dengan aturan PHP (PremiumResolver::statusForStudents) dan dengan wherePremium() (EXISTS) pada
// semua kasus: tiga tingkat (siswa, rombel, sekolah; 8 kombinasi), nilai tepat sama dengan T dan T + 1 detik, rombel
// dari tahun ajaran tidak aktif, dan siswa pindah rombel. Dua test terakhir memakai endpoint ranking sungguhan:
// ranking Student sama dengan ranking Teacher yang disaring dengan aturan PHP.
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP; jalankan php artisan test lalu laporkan hasilnya.

class PremiumRankingPredicateTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->seed(GamificationLevelSeeder::class);
    }

    private function nisn(): string
    {
        return sprintf('54%08d', ++$this->n);
    }

    /** Baris kandidat ranking (assignment aktif pada Academic Year $year di sekolah $school), dengan saringan opsional. */
    private function candidateIds(School $school, AcademicYear $year, ?callable $apply = null): array
    {
        $query = StudentClassAssignment::query()
            ->join('students', 'students.id', '=', 'student_class_assignments.student_id')
            ->join('rombels', 'rombels.id', '=', 'student_class_assignments.rombel_id')
            ->where('student_class_assignments.status', 'active')
            ->where('rombels.school_id', $school->id)
            ->where('rombels.academic_year_id', $year->id);

        if ($apply) {
            $apply($query);
        }

        return $query->orderBy('students.id')->pluck('students.id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return int[] varian C (predikat ranking) */
    private function rankingIds(School $school, AcademicYear $year): array
    {
        return $this->candidateIds($school, $year, fn ($q) => app(PremiumResolver::class)->wherePremiumInRanking($q, $school->id, $year->id, at: $this->t()));
    }

    /** @return int[] varian EXISTS (wherePremium) */
    private function existsIds(School $school, AcademicYear $year): array
    {
        return $this->candidateIds($school, $year, fn ($q) => app(PremiumResolver::class)->wherePremium($q, 'students', $this->t()));
    }

    /** @return int[] aturan PHP (statusForStudents) pada kandidat yang sama */
    private function phpIds(School $school, AcademicYear $year): array
    {
        $ids = $this->candidateIds($school, $year);
        $map = app(PremiumResolver::class)->statusForStudents($ids, $this->t());

        return array_values(array_filter($ids, fn ($id) => isset($map[$id]) && $map[$id]->isPremium));
    }

    private function assertSame3(School $school, AcademicYear $year, string $message): array
    {
        $php = $this->phpIds($school, $year);

        $this->assertSame($php, $this->rankingIds($school, $year), "{$message}: predikat ranking (C) harus sama dengan aturan PHP");
        $this->assertSame($php, $this->existsIds($school, $year), "{$message}: wherePremium (EXISTS) harus sama dengan aturan PHP");

        return $php;
    }

    /** @test */
    public function delapan_kombinasi_siswa_rombel_sekolah_sama_dengan_php(): void
    {
        $t = $this->t();
        $school = $this->fxSchool('SD Rank 8');
        $year = $this->fxAcademicYear($school);
        $a = $this->fxRombel($school, $year, 'VII-A'); // premium (tingkat kelas)
        $b = $this->fxRombel($school, $year, 'VII-B'); // tidak premium

        $s1 = $this->extraStudent($school, $this->nisn(), $a); // kelas ON,  siswa OFF
        $s2 = $this->extraStudent($school, $this->nisn(), $a); // kelas ON,  siswa ON
        $s3 = $this->extraStudent($school, $this->nisn(), $b); // kelas OFF, siswa OFF
        $s4 = $this->extraStudent($school, $this->nisn(), $b); // kelas OFF, siswa ON

        $this->setUntil('rombels', $a->id, $t->addDays(30));
        $this->setUntil('students', $s2->id, $t->addDays(10));
        $this->setUntil('students', $s4->id, $t->addDays(10));

        // Sekolah OFF: s1 (kelas), s2 (kelas dan siswa), s4 (siswa) premium; s3 tidak.
        $this->setUntil('schools', $school->id, null);
        $this->assertSame([$s1->id, $s2->id, $s4->id], $this->assertSame3($school, $year, 'sekolah OFF'));

        // Sekolah ON: semua premium (4 x 2 = 8 kombinasi tercakup).
        $this->setUntil('schools', $school->id, $t->addDays(20));
        $this->assertSame([$s1->id, $s2->id, $s3->id, $s4->id], $this->assertSame3($school, $year, 'sekolah ON'));
    }

    /** @test */
    public function batas_tepat_T_tidak_aktif_dan_T_plus_satu_detik_aktif_pada_tiap_tingkat(): void
    {
        $t = $this->t();
        $school = $this->fxSchool('SD Rank T');
        $year = $this->fxAcademicYear($school);
        $r0 = $this->fxRombel($school, $year, 'VII-A'); // tidak premium
        $r1 = $this->fxRombel($school, $year, 'VII-B'); // premium == T
        $r2 = $this->fxRombel($school, $year, 'VII-C'); // premium T + 1 detik

        $sa = $this->extraStudent($school, $this->nisn(), $r0); // siswa == T      -> tidak
        $sb = $this->extraStudent($school, $this->nisn(), $r0); // siswa T+1 detik -> ya
        $sc = $this->extraStudent($school, $this->nisn(), $r1); // rombel == T     -> tidak
        $sd = $this->extraStudent($school, $this->nisn(), $r2); // rombel T+1      -> ya

        $this->setUntil('students', $sa->id, $t);
        $this->setUntil('students', $sb->id, $t->addSecond());
        $this->setUntil('rombels', $r1->id, $t);
        $this->setUntil('rombels', $r2->id, $t->addSecond());

        $this->assertSame([$sb->id, $sd->id], $this->assertSame3($school, $year, 'siswa dan kelas pada batas T'));

        // Tingkat sekolah tepat T: tidak aktif; T + 1 detik: semua premium.
        $this->setUntil('schools', $school->id, $t);
        $this->assertSame([$sb->id, $sd->id], $this->assertSame3($school, $year, 'sekolah == T'));

        $this->setUntil('schools', $school->id, $t->addSecond());
        $this->assertSame([$sa->id, $sb->id, $sc->id, $sd->id], $this->assertSame3($school, $year, 'sekolah T+1 detik'));
    }

    /** @test */
    public function rombel_tahun_ajaran_tidak_aktif_tidak_dihitung(): void
    {
        $t = $this->t();
        $school = $this->fxSchool('SD Rank Tahun');
        $year = $this->fxAcademicYear($school);
        $oldYear = AcademicYear::create([
            'school_id' => $school->id, 'name' => '2025/2026',
            'start_date' => '2025-07-01', 'end_date' => '2026-06-30', 'is_active' => false,
        ]);

        $oldPrem = $this->fxRombel($school, $oldYear, 'VI-A');   // premium, tahun TIDAK aktif
        $cur = $this->fxRombel($school, $year, 'VII-A');         // tidak premium, tahun aktif
        $curPrem = $this->fxRombel($school, $year, 'VII-B');     // premium, tahun aktif
        $this->setUntil('rombels', $oldPrem->id, $t->addDays(30));
        $this->setUntil('rombels', $curPrem->id, $t->addDays(30));

        // S1: aktif di rombel premium TAHUN LAMA dan di rombel non-premium tahun aktif -> TIDAK premium.
        $s1 = $this->extraStudent($school, $this->nisn(), $oldPrem);
        $this->fxStudentAssignment($s1, $cur);

        // S2: rombel premium tahun lama dan rombel premium tahun aktif -> premium (dari tahun aktif).
        $s2 = $this->extraStudent($school, $this->nisn(), $oldPrem);
        $this->fxStudentAssignment($s2, $curPrem);

        $this->assertSame([$s2->id], $this->assertSame3($school, $year, 'tahun ajaran tidak aktif'));
    }

    /** @test */
    public function siswa_pindah_rombel_mengikuti_rombel_aktif(): void
    {
        $t = $this->t();
        $school = $this->fxSchool('SD Rank Pindah');
        $year = $this->fxAcademicYear($school);
        $premA = $this->fxRombel($school, $year, 'VII-A');
        $nonB = $this->fxRombel($school, $year, 'VII-B');
        $nonD = $this->fxRombel($school, $year, 'VII-D');
        $premC = $this->fxRombel($school, $year, 'VII-C');
        $this->setUntil('rombels', $premA->id, $t->addDays(30));
        $this->setUntil('rombels', $premC->id, $t->addDays(30));

        // S1: pindah dari rombel premium (assignment ended) ke non-premium -> TIDAK premium.
        $s1 = $this->extraStudent($school, $this->nisn(), $premA);
        StudentClassAssignment::where('student_id', $s1->id)->update(['status' => 'ended']);
        $this->fxStudentAssignment($s1, $nonB);

        // S2: pindah dari non-premium ke premium -> premium.
        $s2 = $this->extraStudent($school, $this->nisn(), $nonD);
        StudentClassAssignment::where('student_id', $s2->id)->update(['status' => 'ended']);
        $this->fxStudentAssignment($s2, $premC);

        // S3: kontrol, tetap di rombel premium -> premium.
        $s3 = $this->extraStudent($school, $this->nisn(), $premA);

        $this->assertSame([$s2->id, $s3->id], $this->assertSame3($school, $year, 'pindah rombel'));
    }

    // ------------------------------------------------------------------ ranking sungguhan (HTTP)

    /**
     * Campuran semua kasus di atas pada endpoint ranking: ranking Student harus sama dengan ranking Teacher yang
     * disaring dengan aturan PHP (statusForStudents), pada endpoint rombel dan angkatan, termasuk meta.total.
     *
     * @test
     */
    public function ranking_student_sama_dengan_ranking_teacher_disaring_aturan_php(): void
    {
        $t = $this->t();
        $w = $this->world(); // rombel VII-A (Teacher di sini), siswa penonton
        $rombelB = $this->fxRombel($w['school'], $w['year'], 'VII-B');
        $oldYear = AcademicYear::create([
            'school_id' => $w['school']->id, 'name' => '2025/2026',
            'start_date' => '2025-07-01', 'end_date' => '2026-06-30', 'is_active' => false,
        ]);
        $oldPrem = $this->fxRombel($w['school'], $oldYear, 'VI-A');

        $this->setUntil('students', $w['student']->id, $t->addDays(10));   // penonton premium (agar bisa mengakses)
        $this->setUntil('rombels', $rombelB->id, $t->addDays(30));
        $this->setUntil('rombels', $oldPrem->id, $t->addDays(30));

        $b = $this->extraStudent($w['school'], $this->nisn(), $w['rombel']);   // tidak premium
        $c = $this->extraStudent($w['school'], $this->nisn(), $w['rombel']);   // siswa == T -> tidak
        $d = $this->extraStudent($w['school'], $this->nisn(), $w['rombel']);   // siswa T+1 detik -> premium
        $e = $this->extraStudent($w['school'], $this->nisn(), $rombelB);       // rombel B premium -> premium (angkatan)
        $f = $this->extraStudent($w['school'], $this->nisn(), $rombelB);       // pindah dari B (ended) ke A non-premium -> tidak
        StudentClassAssignment::where('student_id', $f->id)->update(['status' => 'ended']);
        $this->fxStudentAssignment($f, $w['rombel']);
        $g = $this->extraStudent($w['school'], $this->nisn(), $oldPrem);       // rombel premium TAHUN LAMA + A non-premium -> tidak
        $this->fxStudentAssignment($g, $w['rombel']);

        $this->setUntil('students', $c->id, $t);
        $this->setUntil('students', $d->id, $t->addSecond());

        // Poin berbeda supaya urutan jelas.
        foreach ([$b, $c, $d, $e, $f, $g] as $i => $s) {
            \App\Models\Student::whereKey($s->id)->update(['poin' => 10 * ($i + 1)]);
        }

        foreach (['rombel', 'angkatan'] as $kind) {
            $teacher = $this->api('GET', "/api/v1/rankings/{$kind}?per_page=100", $w['teacher']);
            $student = $this->api('GET', "/api/v1/rankings/{$kind}?per_page=100", $w['studentUser']);
            $teacher->assertStatus(200);
            $student->assertStatus(200);

            $teacherIds = array_column($teacher->json('data'), 'student_id');
            $map = app(PremiumResolver::class)->statusForStudents($teacherIds, $t);
            $expected = array_values(array_filter($teacherIds, fn ($id) => isset($map[$id]) && $map[$id]->isPremium));

            $this->assertSame($expected, array_column($student->json('data'), 'student_id'), "ranking {$kind}: Student = Teacher disaring aturan PHP");
            $this->assertSame(count($expected), $student->json('meta.total'), "ranking {$kind}: meta.total");
            $this->assertContains($w['student']->id, array_column($student->json('data'), 'student_id'), 'penonton premium selalu tampil');

            foreach ([$b, $c, $f, $g] as $nonPremium) {
                $this->assertNotContains($nonPremium->id, array_column($student->json('data'), 'student_id'), "ranking {$kind}: siswa non-premium {$nonPremium->id}");
            }
        }

        // Angkatan memuat siswa di rombel B (premium kelas); ranking rombel (hanya VII-A) tidak.
        $angkatan = array_column($this->api('GET', '/api/v1/rankings/angkatan?per_page=100', $w['studentUser'])->json('data'), 'student_id');
        $rombel = array_column($this->api('GET', '/api/v1/rankings/rombel?per_page=100', $w['studentUser'])->json('data'), 'student_id');
        $this->assertContains($e->id, $angkatan);
        $this->assertNotContains($e->id, $rombel);
        $this->assertContains($d->id, $rombel);
    }

    /** @test */
    public function ranking_student_premium_tingkat_sekolah_dan_tingkat_kelas_membuka_baris_yang_sesuai(): void
    {
        $t = $this->t();
        $w = $this->world();
        $this->setUntil('students', $w['student']->id, $t->addDays(10));
        $b = $this->extraStudent($w['school'], $this->nisn(), $w['rombel']);

        // Tingkat kelas: rombel premium membuka seluruh rombel itu.
        $this->setUntil('rombels', $w['rombel']->id, $t->addDays(30));
        $ids = array_column($this->api('GET', '/api/v1/rankings/rombel?per_page=100', $w['studentUser'])->json('data'), 'student_id');
        $this->assertEqualsCanonicalizing([$w['student']->id, $b->id], $ids);

        // Tingkat sekolah: sekolah premium membuka semua; rombel boleh tidak premium.
        $this->setUntil('rombels', $w['rombel']->id, null);
        $this->setUntil('students', $w['student']->id, null);
        $this->setUntil('schools', $w['school']->id, $t->addDays(30));
        $ids = array_column($this->api('GET', '/api/v1/rankings/rombel?per_page=100', $w['studentUser'])->json('data'), 'student_id');
        $this->assertEqualsCanonicalizing([$w['student']->id, $b->id], $ids);
    }
}
