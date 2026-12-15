<?php

namespace App\Services\Premium;

use App\Models\Student;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * FEAT-PREM-001 (DF-08, DF-14; addendum FEAT-Premium bagian 1; errata DB bagian 3).
 *
 * SATU-SATUNYA tempat aturan premium. Tidak boleh disalin ke tempat lain; semua pemanggil memakai class ini.
 *
 * Aturan: siswa premium bila SALAH SATU dari tiga `premium_until` AKTIF pada waktu T:
 *   1. students.premium_until;
 *   2. rombels.premium_until dari assignment `active` siswa pada Academic Year yang `is_active` di SEKOLAH SISWA
 *      (resolver yang sama dengan INTEG-ME-001, activeAssignmentInCurrentAcademicYear());
 *   3. schools.premium_until sekolah siswa.
 * "Aktif" = tidak NULL dan STRICT lebih besar dari T (tepat sama dengan T = tidak aktif). `premium_until` efektif =
 * yang terbesar di antara yang AKTIF; null bila tidak ada. NULL dan nilai kedaluwarsa tidak ikut menentukan hasil
 * (padanan CASE WHEN x > :t THEN x END sebelum GREATEST pada errata bagian 3). Siswa tanpa assignment aktif hanya
 * dinilai dari tingkat 1 dan 3.
 *
 * T = waktu sekarang UTC dari APLIKASI (bukan now() database; kolom bertipe timestamp tanpa zona). Tidak ada state
 * yang disimpan antar-panggilan (aman untuk worker yang hidup lintas request); tiap panggilan membaca T sekali.
 *
 * Penyimpanan: nilai kolom adalah string `Y-m-d H:i:s` dalam UTC dan SENGAJA tidak memakai cast Eloquent, supaya
 * tafsirnya tidak bergantung APP_TIMEZONE. Semua baca/tulis lewat parseUtc(), toDb(), iso() di sini.
 *
 * Daftar (ranking, GET /students) memakai statusForStudents()/attach(): SATU query untuk banyak siswa, bukan
 * pemanggilan per baris.
 *
 * FEAT-PREM-002: aturan yang SAMA punya TIGA bentuk. (1) evaluate(), varian PHP. (2) wherePremium(), varian SQL umum
 * (EXISTS berkorelasi; tidak lagi dipakai ranking, dipertahankan sebagai padanan SQL umum dan pembanding kesetaraan).
 * (3) wherePremiumInRanking(), varian SQL KHUSUS RANKING (opsi C) yang dipakai RankingService untuk pemanggil Student.
 * Kesetaraan dikunci PremiumResolverSqlTest ((2) vs (1)), PremiumRankingPredicateTest dan PremiumBoundaryTest ((3), (2),
 * (1)); mengubah aturan berarti mengubah ketiganya.
 * T dibulatkan ke detik penuh (nilai premium_until selalu detik penuh), supaya PHP dan SQL tidak berbeda hasil.
 */
class PremiumResolver
{
    /** Waktu acuan T: sekarang, UTC. Ikut Carbon::setTestNow()/travelTo() di test. */
    public function now(): CarbonImmutable
    {
        return Carbon::now('UTC')->toImmutable()->setMicrosecond(0);
    }

    public function statusForStudent(Student|int $student, ?CarbonInterface $at = null): PremiumStatus
    {
        $id = $student instanceof Student ? (int) $student->id : $student;

        return $this->statusForStudents([$id], $at)[$id] ?? $this->evaluate(null, null, null, $this->moment($at));
    }

    /**
     * @param  int[]  $studentIds
     * @return array<int, PremiumStatus>  dikunci id siswa; id yang tidak ada tidak muncul.
     */
    public function statusForStudents(array $studentIds, ?CarbonInterface $at = null): array
    {
        $ids = array_values(array_unique(array_map('intval', $studentIds)));

        if ($ids === []) {
            return [];
        }

        $t = $this->moment($at);

        // Satu query. Academic Year aktif dan assignment aktif masing-masing dijamin paling banyak satu baris
        // (uq_academic_years_one_active_per_school, uq_sca_one_active_per_student_year), jadi join ini tidak
        // menggandakan baris. Academic Year diambil dari SEKOLAH SISWA (students.school_id).
        $rows = DB::table('students as s')
            ->join('schools as sc', 'sc.id', '=', 's.school_id')
            ->leftJoin('academic_years as ay', function ($join) {
                $join->on('ay.school_id', '=', 's.school_id')->where('ay.is_active', '=', true);
            })
            ->leftJoin('student_class_assignments as sca', function ($join) {
                $join->on('sca.student_id', '=', 's.id')
                    ->on('sca.academic_year_id', '=', 'ay.id')
                    ->where('sca.status', '=', 'active');
            })
            ->leftJoin('rombels as r', 'r.id', '=', 'sca.rombel_id')
            ->whereIn('s.id', $ids)
            ->select([
                's.id',
                's.premium_until as student_until',
                'r.premium_until as rombel_until',
                'sc.premium_until as school_until',
            ])
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row->id] = $this->evaluate(
                self::parseUtc($row->student_until),
                self::parseUtc($row->rombel_until),
                self::parseUtc($row->school_until),
                $t,
            );
        }

        return $result;
    }

    /**
     * Pasang PremiumStatus pada tiap Student (relasi `premiumStatus`, tidak disimpan) dengan SATU query.
     * Dipakai resource daftar/detail; Student yang tidak ada di database dilewati.
     *
     * @param iterable<Student> $students
     */
    public function attach(iterable $students, bool $exposeSources = false, ?CarbonInterface $at = null): void
    {
        $list = is_array($students) ? $students : iterator_to_array($students, false);

        if ($list === []) {
            return;
        }

        $map = $this->statusForStudents(array_map(fn (Student $s) => (int) $s->id, $list), $at);

        foreach ($list as $student) {
            $status = $map[(int) $student->id] ?? null;

            if ($status) {
                $student->setRelation('premiumStatus', $exposeSources ? $status->exposingSources() : $status);
            }
        }
    }

    /** Aturan murni (tanpa database): dipanggil statusForStudents() dan diuji langsung. */
    public function evaluate(
        ?CarbonImmutable $student,
        ?CarbonImmutable $rombel,
        ?CarbonImmutable $school,
        CarbonInterface $t,
    ): PremiumStatus {
        $effective = null;

        foreach ([$student, $rombel, $school] as $until) {
            if ($until !== null && $until->greaterThan($t) && ($effective === null || $until->greaterThan($effective))) {
                $effective = $until;
            }
        }

        return new PremiumStatus(
            isPremium: $effective !== null,
            effectiveUntil: $effective,
            sources: ['student' => $student, 'rombel' => $rombel, 'school' => $school],
        );
    }

    /**
     * Saring $query ke siswa yang PREMIUM pada T (aturan sama dengan evaluate()): students.premium_until aktif, ATAU
     * schools.premium_until sekolah siswa aktif, ATAU rombels.premium_until dari assignment `active` siswa pada Academic
     * Year `is_active` di sekolah siswa aktif. "Aktif" = `> T` strict; NULL dan nilai kedaluwarsa tidak dihitung.
     * Tanpa join tambahan pada $query (EXISTS berkorelasi), jadi tidak menggandakan baris; biayanya mengikuti jumlah siswa
     * kandidat (satu angkatan), bukan ukuran tabel (lihat catatan di dalam).
     * CATATAN: RankingService TIDAK memakai method ini sejak opsi C (lihat wherePremiumInRanking()).
     *
     * @param EloquentBuilder|QueryBuilder $query     harus sudah memuat tabel siswa (bawaan alias `students`)
     * @param string                       $studentTable nama/alias tabel siswa pada $query (hanya huruf kecil dan _)
     */
    public function wherePremium(EloquentBuilder|QueryBuilder $query, string $studentTable = 'students', ?CarbonInterface $at = null): void
    {
        if (!preg_match('/^[a-z_]+$/', $studentTable)) {
            throw new \InvalidArgumentException('Nama tabel siswa tidak valid');
        }

        $t = self::toDb($this->moment($at));
        $s = $studentTable;

        // Klausa sekolah dan kelas memakai EXISTS BERKORELASI (varian yang dipertahankan). Putaran 2 AC (7) mencoba
        // subquery tak-berkorelasi `IN`: terukur TIDAK lebih cepat (planner memindai seluruh tabel `students` dan
        // membangun himpunan premium dari seluruh assignment aktif, biayanya mengikuti ukuran tabel), sehingga
        // Pemilik memutuskan kembali ke EXISTS berkorelasi (keputusan B, 5 Des 2026). Rinci dan angkanya ada di
        // docs/team-log/FEAT-PREM-002.md; RankingPerformanceProbeTest masih memuat varian subquery sebagai pembanding.
        // Klausa kelas: rombel dari assignment `active` pada Academic Year aktif SEKOLAH SISWA.
        $query->whereRaw(
            "(
                {$s}.premium_until > CAST(? AS timestamp)
                OR EXISTS (
                    SELECT 1 FROM schools sc_prem
                    WHERE sc_prem.id = {$s}.school_id AND sc_prem.premium_until > CAST(? AS timestamp)
                )
                OR EXISTS (
                    SELECT 1
                    FROM academic_years ay_prem
                    JOIN student_class_assignments sca_prem
                        ON sca_prem.academic_year_id = ay_prem.id
                       AND sca_prem.student_id = {$s}.id
                       AND sca_prem.status = 'active'
                    JOIN rombels r_prem ON r_prem.id = sca_prem.rombel_id
                    WHERE ay_prem.school_id = {$s}.school_id
                      AND ay_prem.is_active = true
                      AND r_prem.premium_until > CAST(? AS timestamp)
                )
            )",
            [$t, $t, $t]
        );
    }

    /**
     * FEAT-PREM-002 opsi C (keputusan Pemilik, 5 Des 2026): padanan SQL KHUSUS RANKING dari aturan premium, tanpa subquery
     * per kandidat. evaluate() dan wherePremium() TIDAK diubah; method ini menambah satu bentuk lagi dari aturan yang
     * SAMA dan dikunci test kesetaraan terhadap statusForStudents() (PremiumRankingPredicateTest).
     *
     * Premium bila: students.premium_until aktif, ATAU schools.premium_until sekolah siswa aktif (subquery tak-berkorelasi,
     * dijalankan sekali), ATAU baris INI adalah assignment `active` siswa itu pada Academic Year aktif SEKOLAH SISWA dan
     * rombels.premium_until baris ini aktif ("aktif" = `> T` strict, T detik penuh, sama dengan wherePremium()).
     *
     * Syarat pemakaian (dijamin oleh pemanggil): $query sudah memuat tabel siswa, assignment, dan rombel yang digabung
     * ({$rombel}.id = {$assignment}.rombel_id; {$assignment}.student_id = {$student}.id); $schoolId = sekolah pemanggil dan
     * $academicYearId = Academic Year AKTIF sekolah itu (RankingService mengambil keduanya dari resolver yang sama dengan
     * resolveOwnRombel). Klausa kelas memakai kolom rombel dari baris yang sudah di-join, jadi biayanya tidak bergantung
     * pada jumlah rombel atau siswa di seluruh tabel. Karena `{$assignment}.status = 'active'` dan
     * `{$assignment}.academic_year_id = $academicYearId` dicek eksplisit, baris itu adalah satu-satunya assignment aktif siswa
     * pada tahun ajaran aktif (indeks unik parsial), yaitu persis assignment yang dipakai aturan.
     */
    public function wherePremiumInRanking(
        EloquentBuilder|QueryBuilder $query,
        int $schoolId,
        int $academicYearId,
        string $studentTable = 'students',
        string $rombelTable = 'rombels',
        string $assignmentTable = 'student_class_assignments',
        ?CarbonInterface $at = null,
    ): void {
        foreach ([$studentTable, $rombelTable, $assignmentTable] as $name) {
            if (!preg_match('/^[a-z_]+$/', $name)) {
                throw new \InvalidArgumentException('Nama tabel tidak valid');
            }
        }

        $t = self::toDb($this->moment($at));
        [$s, $r, $a] = [$studentTable, $rombelTable, $assignmentTable];

        $query->whereRaw(
            "(
                {$s}.premium_until > CAST(? AS timestamp)
                OR {$s}.school_id IN (
                    SELECT sc_prem.id FROM schools sc_prem
                    WHERE sc_prem.premium_until > CAST(? AS timestamp)
                )
                OR (
                    {$s}.school_id = ?
                    AND {$a}.status = 'active'
                    AND {$a}.academic_year_id = ?
                    AND {$r}.premium_until > CAST(? AS timestamp)
                )
            )",
            [$t, $t, $schoolId, $academicYearId, $t]
        );
    }

    /**
     * FEAT-ADMIN-004 (K2): penyaring daftar siswa menurut status premium EFEKTIF pada waktu T (GET /students, Super Admin).
     * METODE BARU; aturan di atas TIDAK diubah. Predikat SQL ini adalah padanan evaluate() dan DIKUNCI oleh
     * PremiumListFilterEquivalenceTest terhadap evaluate() untuk seluruh kombinasi tiga tingkat:
     *  - "aktif" = kolom TIDAK NULL dan STRICT lebih besar dari T (tepat sama dengan T = tidak aktif);
     *  - siswa premium bila SALAH SATU aktif: students.premium_until, schools.premium_until (sekolah siswa), atau
     *    rombels.premium_until dari assignment `active` siswa pada Academic Year yang `is_active` di SEKOLAH SISWA
     *    (syarat yang sama dengan join statusForStudents(); siswa tanpa assignment aktif hanya dinilai dari dua tingkat lain);
     *  - `inactive` = negasi predikat itu. Tiap bagian memakai `IS NOT NULL AND` sehingga bernilai boolean (bukan NULL),
     *    jadi NOT (...) tidak membuang baris yang kolomnya NULL.
     * Bagian rombel memakai IN berpasangan (id, school_id) yang TIDAK berkorelasi, supaya PostgreSQL menghitungnya
     * sekali (hashed), bukan sekali per siswa; semua kolom pasangan NOT NULL sehingga negasinya tetap benar.
     * T diikat dengan pecahan mikrodetik (`Y-m-d H:i:s.u`), sama presisinya dengan perbandingan evaluate().
     * Query harus memakai tabel `students` tanpa alias. Satu predikat, tanpa query per baris.
     */
    public function whereEffectivelyPremium(EloquentBuilder $students, bool $premium, ?CarbonInterface $at = null): EloquentBuilder
    {
        $t = $this->moment($at)->format('Y-m-d H:i:s.u');

        $predicate = '('
            . '(students.premium_until IS NOT NULL AND students.premium_until > ?)'
            . ' OR EXISTS (SELECT 1 FROM schools AS pf_sc WHERE pf_sc.id = students.school_id'
            . ' AND pf_sc.premium_until IS NOT NULL AND pf_sc.premium_until > ?)'
            . ' OR (students.id, students.school_id) IN (SELECT pf_sca.student_id, pf_ay.school_id'
            . ' FROM student_class_assignments AS pf_sca'
            . ' JOIN academic_years AS pf_ay ON pf_ay.id = pf_sca.academic_year_id AND pf_ay.is_active = true'
            . ' JOIN rombels AS pf_r ON pf_r.id = pf_sca.rombel_id'
            . " WHERE pf_sca.status = 'active'"
            . ' AND pf_r.premium_until IS NOT NULL AND pf_r.premium_until > ?)'
            . ')';

        return $students->whereRaw($premium ? $predicate : "NOT {$predicate}", [$t, $t, $t]);
    }

    // --- konversi waktu (satu tempat) -----------------------------------------------------------------------

    /** Nilai kolom database (UTC, mis. "2027-01-31 16:59:59" atau dengan pecahan) -> CarbonImmutable UTC. */
    public static function parseUtc(?string $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value, 'UTC')->utc();
    }

    /** CarbonImmutable -> string kolom (UTC, detik penuh). */
    public static function toDb(?CarbonInterface $value): ?string
    {
        return $value?->clone()->utc()->format('Y-m-d H:i:s');
    }

    /** ISO 8601 UTC dengan akhiran Z (format yang sama dengan qr_regenerated_at); null bila kosong. */
    public static function iso(?CarbonInterface $value): ?string
    {
        return $value?->clone()->utc()->toIso8601ZuluString();
    }

    /** Nilai mentah kolom -> ISO 8601 UTC; dipakai SchoolResource dan RombelPremiumResource. */
    public static function isoFromDb(?string $value): ?string
    {
        return self::iso(self::parseUtc($value));
    }

    private function moment(?CarbonInterface $at): CarbonImmutable
    {
        return $at ? CarbonImmutable::instance($at)->utc() : $this->now();
    }
}
