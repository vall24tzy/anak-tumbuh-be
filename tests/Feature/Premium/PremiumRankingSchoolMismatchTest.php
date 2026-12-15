<?php

namespace Tests\Feature\Premium;

use App\Models\Student;
use App\Models\StudentClassAssignment;
use App\Services\Premium\PremiumResolver;
use Database\Seeders\GamificationLevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PREM-002 (tindak lanjut pemeriksaan pembanding 13 Des 2026): perilaku ranking bila `students.school_id` SISWA
// BERBEDA dari sekolah pemanggil / sekolah rombel (anomali data: tidak ada constraint database yang menjaganya, hanya
// pemeriksaan di service; contoh sumber: ubah data manual). Aturan premium menilai "sekolah siswa" (students.school_id) pada
// tingkat sekolah, dan rombel dari Academic Year aktif di sekolah siswa itu (PremiumResolver docblock; errata DB bagian 3).
//
// Yang dikunci:
//   1. Pada anomali sederhana, ranking Student SAMA dengan aturan PHP (statusForStudents).
//   2. Ranking Student TIDAK PERNAH lebih longgar daripada aturan PHP (tidak ada siswa non-premium yang tampil).
//   3. Pada anomali ganda (assignment memakai Academic Year sekolah siswa tetapi rombel milik sekolah lain; bentuk yang
//      sudah ditolak assertRombelMatchesAcademicYear) ranking menyembunyikan siswa yang menurut aturan PHP premium.
//      Ini PERILAKU SAAT INI (fail-closed), bukan aturan bisnis baru; dikunci agar perubahan di masa depan disengaja.
//   4. Syarat pengaman pada klausa kelas (`status = 'active'` dan `academic_year_id` = tahun aktif) dikunci langsung pada
//      predikat, dengan query yang TIDAK menyaring keduanya: query ranking sudah menjaga invarian itu, jadi lewat HTTP
//      syarat tersebut tidak terlihat.
// Teacher tidak terpengaruh dan tetap melihat semua siswa.
//
// STATUS EKSEKUSI: dijalankan di sandbox (PHP 8.3.6, PostgreSQL 16) hanya sebagai pembanding; hasil lokal (PHP 8.3.30)
// belum ada.

class PremiumRankingSchoolMismatchTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->seed(GamificationLevelSeeder::class);
    }

    /**
     * Sekolah penonton V (world) dan sekolah lain O. Penonton Student premium (tingkat siswa) di rombel VII-A milik V.
     *
     * @return array<string, mixed>
     */
    private function setup2Schools(): array
    {
        $w = $this->world();
        $this->setUntil('students', $w['student']->id, $this->t()->addDays(10));

        $other = $this->fxSchool('SD Lain');
        $otherYear = $this->fxAcademicYear($other);
        $otherRombel = $this->fxRombel($other, $otherYear, 'VII-A');

        return $w + ['other' => $other, 'otherYear' => $otherYear, 'otherRombel' => $otherRombel];
    }

    /** Siswa di rombel VII-A milik V, tetapi students.school_id dipindah ke sekolah O (anomali sederhana). */
    private function mismatchedStudent(array $m): Student
    {
        $x = $this->extraStudent($m['school'], sprintf('59%08d', ++$this->n), $m['rombel']);
        DB::table('students')->where('id', $x->id)->update(['school_id' => $m['other']->id]);

        return $x->refresh();
    }

    /** @return int[] id siswa yang tampil pada ranking rombel untuk $user */
    private function visible(string $kind, $user): array
    {
        $r = $this->api('GET', "/api/v1/rankings/{$kind}?per_page=100", $user);
        $r->assertStatus(200);

        return array_map('intval', array_column($r->json('data'), 'student_id'));
    }

    /** @return int[] dari $ids, yang premium menurut aturan PHP */
    private function phpPremium(array $ids): array
    {
        $map = app(PremiumResolver::class)->statusForStudents($ids, $this->t());

        return array_values(array_filter($ids, fn ($id) => isset($map[$id]) && $map[$id]->isPremium));
    }

    /** Invarian 1 dan 2, pada kedua endpoint: ranking Student = aturan PHP atas kandidat (daftar Teacher). */
    private function assertMatchesPhp(array $m, string $message): array
    {
        $visibleRombel = [];

        foreach (['rombel', 'angkatan'] as $kind) {
            $candidates = $this->visible($kind, $m['teacher']);
            $visible = $this->visible($kind, $m['studentUser']);
            $expected = $this->phpPremium($candidates);

            $this->assertSame($expected, $visible, "{$message} ({$kind}): ranking Student = aturan PHP atas kandidat");
            $this->assertEmpty(array_diff($visible, $this->phpPremium($candidates)), "{$message} ({$kind}): tidak ada siswa non-premium yang tampil");

            if ($kind === 'rombel') {
                $visibleRombel = $visible;
            }
        }

        return $visibleRombel;
    }

    /** @test */
    public function siswa_dengan_school_id_beda_tidak_ikut_premium_rombel_atau_premium_sekolah_penonton(): void
    {
        $t = $this->t();
        $m = $this->setup2Schools();
        $x = $this->mismatchedStudent($m);

        $this->assertContains($x->id, $this->visible('rombel', $m['teacher']), 'Teacher tetap melihat semua siswa rombel');

        // Tanpa premium apa pun milik X: tidak tampil.
        $visible = $this->assertMatchesPhp($m, 'tanpa premium');
        $this->assertNotContains($x->id, $visible);

        // Rombel penonton premium: rombel dinilai dari Academic Year aktif SEKOLAH SISWA (O), jadi tidak berlaku untuk X.
        $this->setUntil('rombels', $m['rombel']->id, $t->addDays(30));
        $visible = $this->assertMatchesPhp($m, 'rombel penonton premium');
        $this->assertNotContains($x->id, $visible, 'premium rombel V tidak berlaku untuk siswa ber-school_id O');

        // Sekolah PENONTON (V) premium: tingkat sekolah dinilai dari sekolah SISWA (O), jadi tidak berlaku untuk X.
        $this->setUntil('rombels', $m['rombel']->id, null);
        $this->setUntil('schools', $m['school']->id, $t->addDays(30));
        $visible = $this->assertMatchesPhp($m, 'sekolah penonton premium');
        $this->assertNotContains($x->id, $visible, 'premium sekolah V tidak berlaku untuk siswa ber-school_id O');
    }

    /** @test */
    public function siswa_dengan_school_id_beda_mengikuti_premium_sekolahnya_sendiri_dan_premium_siswa(): void
    {
        $t = $this->t();
        $m = $this->setup2Schools();
        $x = $this->mismatchedStudent($m);

        // Sekolah SISWA (O) premium: X premium menurut aturan ("sekolah siswa"), dan ranking sama.
        $this->setUntil('schools', $m['other']->id, $t->addDays(30));
        $visible = $this->assertMatchesPhp($m, 'sekolah siswa premium');
        $this->assertContains($x->id, $visible);

        // Premium tingkat siswa tidak bergantung sekolah.
        $this->setUntil('schools', $m['other']->id, null);
        $this->setUntil('students', $x->id, $t->addDays(30));
        $visible = $this->assertMatchesPhp($m, 'siswa premium');
        $this->assertContains($x->id, $visible);
    }

    /** @test */
    public function anomali_ganda_ranking_menyembunyikan_siswa_yang_menurut_aturan_php_premium_dan_tidak_pernah_sebaliknya(): void
    {
        $t = $this->t();
        $m = $this->setup2Schools();
        $x = $this->mismatchedStudent($m);

        // Assignment X: rombel milik V (premium), tetapi academic_year_id milik O (tahun aktif sekolah siswa).
        StudentClassAssignment::where('student_id', $x->id)->delete();
        DB::table('student_class_assignments')->insert([
            'student_id' => $x->id, 'school_id' => $m['school']->id, 'rombel_id' => $m['rombel']->id,
            'academic_year_id' => $m['otherYear']->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->setUntil('rombels', $m['rombel']->id, $t->addDays(30));

        // Aturan PHP: assignment aktif pada tahun aktif sekolah siswa (O) -> rombel premium -> premium.
        $this->assertContains($x->id, $this->phpPremium([$x->id]), 'aturan PHP menilai X premium');

        // Ranking: baris X ada untuk Teacher, tetapi untuk Student disembunyikan (fail-closed); tidak pernah lebih longgar.
        $this->assertContains($x->id, $this->visible('rombel', $m['teacher']));
        $visible = $this->visible('rombel', $m['studentUser']);
        $this->assertNotContains($x->id, $visible, 'perilaku saat ini: disembunyikan (fail-closed)');

        foreach (['rombel', 'angkatan'] as $kind) {
            $candidates = $this->visible($kind, $m['teacher']);
            $this->assertEmpty(
                array_diff($this->visible($kind, $m['studentUser']), $this->phpPremium($candidates)),
                "ranking {$kind}: tidak pernah menampilkan siswa non-premium",
            );
        }
    }

    /** Predikat ranking dipanggil pada query yang TIDAK menyaring status dan tahun ajaran assignment. */
    private function predicateSees(array $m, Student $x): bool
    {
        $query = StudentClassAssignment::query()
            ->join('students', 'students.id', '=', 'student_class_assignments.student_id')
            ->join('rombels', 'rombels.id', '=', 'student_class_assignments.rombel_id')
            ->where('students.id', $x->id);
        app(PremiumResolver::class)->wherePremiumInRanking($query, $m['school']->id, $m['year']->id, at: $this->t());

        return $query->exists();
    }

    /** @test */
    public function predikat_tidak_menghitung_premium_rombel_dari_assignment_ended_atau_tahun_ajaran_tidak_aktif(): void
    {
        $t = $this->t();
        $m = $this->setup2Schools();
        $this->setUntil('rombels', $m['rombel']->id, $t->addDays(30)); // rombel VII-A (tahun aktif V) premium

        // (a) assignment `ended` pada rombel premium: bukan assignment aktif, jadi tidak membawa premium rombel.
        $ended = $this->extraStudent($m['school'], sprintf('59%08d', ++$this->n), $m['rombel']);
        StudentClassAssignment::where('student_id', $ended->id)->update(['status' => 'ended']);
        $this->assertSame([], $this->phpPremium([$ended->id]), 'aturan PHP: tidak premium');
        $this->assertFalse($this->predicateSees($m, $ended), "syarat status = 'active' pada predikat");

        // (b) assignment aktif tetapi academic_year_id bukan tahun aktif sekolah: tidak membawa premium rombel.
        $oldYear = \App\Models\AcademicYear::create([
            'school_id' => $m['school']->id, 'name' => '2025/2026',
            'start_date' => '2025-07-01', 'end_date' => '2026-06-30', 'is_active' => false,
        ]);
        $old = $this->extraStudent($m['school'], sprintf('59%08d', ++$this->n), $m['rombel']);
        StudentClassAssignment::where('student_id', $old->id)->update(['academic_year_id' => $oldYear->id]);
        $this->assertSame([], $this->phpPremium([$old->id]), 'aturan PHP: tidak premium');
        $this->assertFalse($this->predicateSees($m, $old), 'syarat academic_year_id = tahun aktif pada predikat');

        // Kontrol: assignment aktif pada tahun aktif di rombel premium memang terlihat.
        $ok = $this->extraStudent($m['school'], sprintf('59%08d', ++$this->n), $m['rombel']);
        $this->assertSame([$ok->id], $this->phpPremium([$ok->id]));
        $this->assertTrue($this->predicateSees($m, $ok));
    }
}
