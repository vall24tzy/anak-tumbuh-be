<?php

namespace Tests\Feature\Premium;

use App\Models\AcademicYear;
use App\Models\Rombel;
use App\Models\School;
use App\Models\StudentClassAssignment;
use App\Services\Premium\PremiumResolver;
use Database\Seeders\GamificationLevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PREM-002 AC (7): performa ranking angkatan dengan penyaringan premium. Protokol Pemilik (putaran 2); putaran 3
// mengukur varian yang DIKIRIM (EXISTS berkorelasi, keputusan B) terhadap varian subquery tak-berkorelasi yang dicoba
// dan tidak dipakai:
//   - data sintetis lewat insert massal: minimal 10.000 siswa dan 300 rombel dari beberapa sekolah; sekolah sasaran
//     punya satu angkatan 1.051 kandidat (30 rombel x 35 siswa + penonton); sekolah lain memuat sebaran premium
//     (sekolah, kelas, siswa) supaya himpunan premium tidak kosong;
//   - ANALYZE dahulu; tiap varian dijalankan PERF_RUNS (bawaan 20) kali, dilaporkan median dan p95;
//   - varian: tanpa saringan, saringan DIKIRIM (EXISTS berkorelasi), dan subquery tak-berkorelasi (pembanding)
//     pada tiga skenario: premium tingkat siswa, kelas, sekolah; SQL dan HTTP end-to-end;
//   - EXPLAIN (ANALYZE, BUFFERS) tingkat kelas sebelum (lama) dan sesudah (baru); versi PostgreSQL dicatat;
//   - hasil kedua varian pada data yang sama harus IDENTIK (assertion), lalu verdict terhadap ambang Pemilik.
//
// Putaran 6 (opsi C, keputusan Pemilik): varian yang dikirim adalah predikat khusus ranking
// (PremiumResolver::wherePremiumInRanking); EXISTS (wherePremium) dan subquery menjadi pembanding. Protokol dan ambang SAMA
// dengan putaran 5; tiga putaran terpisah (PERF_OUT=perf-prem-002-r6a.txt, -r6b.txt, -r6c.txt), semua tingkat.
//
// Putaran 5 (protokol reviewer): minimal 3.000 rombel dari banyak sekolah (bawaan 100 sekolah lain x 30 rombel) dan minimal
// 10.000 siswa (bawaan 4 siswa per rombel di sekolah lain; PERF_NOISE_PER_ROMBEL), karena tabel rombels di produksi memuat
// seluruh rombel semua sekolah dan biaya saringan bisa bergantung pada ukuran tabel itu.
//
// PROBE, bukan test fungsional: DILEWATI kecuali RUN_PERF=1. Isi database uji (RefreshDatabase; JANGAN arahkan ke
// Supabase). Hasil ditulis ke storage/perf-prem-002.txt.
//
//   cmd:   set RUN_PERF=1 & php artisan test --filter=RankingPerformanceProbeTest --no-ansi
//   bash:  RUN_PERF=1 php artisan test --filter=RankingPerformanceProbeTest --no-ansi
//   Skala (opsional): PERF_SCHOOLS (sekolah lain, bawaan 100), PERF_ROMBELS (rombel per sekolah, bawaan 30),
//   PERF_PER_ROMBEL (bawaan 35), PERF_RUNS (bawaan 20).
//   Pilihan lain: PERF_SCENARIOS (daftar dipisah koma dari: siswa, kelas, sekolah; bawaan semua) dan PERF_OUT (nama
//   berkas hasil di folder storage; bawaan perf-prem-002.txt). Putaran 4 (keputusan Pemilik: opsi 2) menjalankan probe
//   TIGA KALI terpisah hanya untuk tingkat kelas: PERF_SCENARIOS=kelas, PERF_OUT=perf-prem-002-r4a.txt, -r4b.txt, -r4c.txt.
//
// Ambang penerimaan AC (7), per skenario, untuk 1.051 kandidat: saringan menambah paling banyak 10 ms SQL ATAU paling
// banyak 2 kali angka dasar, DAN paling banyak 20 ms pada HTTP end-to-end (Student dengan saringan dikurangi Teacher
// tanpa saringan, median).
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP.

class RankingPerformanceProbeTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers;

    private const ID_BASE = 10_000_000; // id eksplisit untuk baris massal supaya tidak bentrok dengan fixture

    private const FAR = '2099-12-31 23:59:59';

    private int $next = 0;

    /** Sisipkan siswa aktif (users + students + assignment) untuk tiap rombel lewat insert massal. */
    private function bulkStudents(School $school, AcademicYear $year, array $rombelIds, int $perRombel): void
    {
        $users = $students = $assignments = [];

        foreach ($rombelIds as $rombelId) {
            for ($k = 0; $k < $perRombel; $k++) {
                $i = ++$this->next;
                $id = self::ID_BASE + $i;

                $users[] = ['id' => $id, 'role' => 'student', 'username' => sprintf('9%09d', $i), 'password' => 'x'];
                $students[] = [
                    'id' => $id, 'user_id' => $id, 'school_id' => $school->id, 'fullname' => "Siswa P{$i}",
                    'nisn' => sprintf('9%09d', $i), 'gender' => 'laki-laki', 'poin' => ($i * 7) % 500, 'status' => 'active',
                ];
                $assignments[] = [
                    'student_id' => $id, 'school_id' => $school->id, 'rombel_id' => $rombelId,
                    'academic_year_id' => $year->id, 'status' => 'active',
                ];
            }
        }

        foreach ([['users', $users], ['students', $students], ['student_class_assignments', $assignments]] as [$table, $rows]) {
            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
    }

    /** @return array{0: float, 1: float} [median, p95] dalam ms. */
    private function stats(callable $fn, int $runs): array
    {
        $fn(); // pemanasan
        $times = [];

        for ($i = 0; $i < $runs; $i++) {
            $t0 = hrtime(true);
            $fn();
            $times[] = (hrtime(true) - $t0) / 1e6;
        }

        sort($times);
        $n = count($times);
        $median = $n % 2 ? $times[intdiv($n, 2)] : ($times[$n / 2 - 1] + $times[$n / 2]) / 2;
        $p95 = $times[max(0, (int) ceil(0.95 * $n) - 1)];

        return [round($median, 2), round($p95, 2)];
    }

    /** Varian SUBQUERY tak-berkorelasi (`IN`): dicoba pada putaran 2 dan TIDAK dipakai; hanya pembanding probe. */
    private function applySubquery($query): void
    {
        $t = PremiumResolver::toDb($this->t());

        $query->whereRaw(
            "(
                students.premium_until > CAST(? AS timestamp)
                OR students.school_id IN (
                    SELECT sc_prem.id FROM schools sc_prem
                    WHERE sc_prem.premium_until > CAST(? AS timestamp)
                )
                OR students.id IN (
                    SELECT sca_prem.student_id
                    FROM student_class_assignments sca_prem
                    JOIN rombels r_prem
                        ON r_prem.id = sca_prem.rombel_id
                       AND r_prem.premium_until > CAST(? AS timestamp)
                    JOIN academic_years ay_prem
                        ON ay_prem.id = sca_prem.academic_year_id
                       AND ay_prem.is_active = true
                    JOIN students s_prem
                        ON s_prem.id = sca_prem.student_id
                       AND s_prem.school_id = ay_prem.school_id
                    WHERE sca_prem.status = 'active'
                )
            )",
            [$t, $t, $t]
        );
    }

    /** Query yang sama dengan RankingService::baseQuery() untuk angkatan; $mode: none, ranking (opsi C, dikirim), exists (wherePremium; pembanding), subquery (pembanding). */
    private function angkatanQuery(int $schoolId, int $yearId, string $mode)
    {
        $query = StudentClassAssignment::query()
            ->join('students', 'students.id', '=', 'student_class_assignments.student_id')
            ->join('rombels', 'rombels.id', '=', 'student_class_assignments.rombel_id')
            ->where('student_class_assignments.status', 'active')
            ->where('rombels.school_id', $schoolId)
            ->where('rombels.grade_level', 7)
            ->where('rombels.academic_year_id', $yearId)
            ->orderByDesc('students.poin')->orderBy('students.fullname')->orderBy('students.id')
            ->select('students.id as student_id', 'students.fullname as name', 'rombels.name as rombel', 'students.poin as poin')
            ->limit(100);

        if ($mode === 'exists') {
            app(PremiumResolver::class)->wherePremium($query, 'students', $this->t());
        } elseif ($mode === 'subquery') {
            $this->applySubquery($query);
        } elseif ($mode === 'ranking') {
            // Opsi C (varian yang dikirim): predikat khusus ranking tanpa subquery per kandidat.
            app(PremiumResolver::class)->wherePremiumInRanking($query, $schoolId, $yearId, at: $this->t());
        }

        return $query;
    }

    /** @return string[] baris rencana eksekusi. */
    private function explain($query): array
    {
        $plan = DB::select('EXPLAIN (ANALYZE, BUFFERS) ' . $query->toSql(), $query->getBindings());

        return array_map(fn ($row) => (string) (((array) $row)['QUERY PLAN'] ?? ''), $plan);
    }

    /** @test */
    public function ukur_ranking_angkatan_dengan_dan_tanpa_penyaringan_premium(): void
    {
        if (getenv('RUN_PERF') !== '1') {
            $this->markTestSkipped('Probe performa: jalankan dengan RUN_PERF=1 (lihat catatan di berkas ini dan team log FEAT-PREM-002).');
        }

        $this->freezeNow();
        $this->seed(GamificationLevelSeeder::class);

        // Protokol reviewer (putaran 5): minimal 3.000 rombel dari banyak sekolah dan minimal 10.000 siswa, karena tabel
        // rombels di produksi memuat seluruh rombel semua sekolah. Bawaan: 100 sekolah lain x 30 rombel = 3.000 rombel
        // (+30 rombel sasaran) dengan 4 siswa per rombel (12.000 siswa) + 1.051 kandidat sasaran.
        $nOther = (int) (getenv('PERF_SCHOOLS') ?: 100);
        $nRombels = (int) (getenv('PERF_ROMBELS') ?: 30);
        $noisePerRombel = (int) (getenv('PERF_NOISE_PER_ROMBEL') ?: 4);
        $runs = (int) (getenv('PERF_RUNS') ?: 20);

        // Sekolah sasaran (grade 7) + penonton Student dan Teacher lewat fixture (id kecil).
        $w = $this->world();
        $rombelIds = [$w['rombel']->id];
        for ($r = 2; $r <= $nRombels; $r++) {
            $rombelIds[] = $this->fxRombel($w['school'], $w['year'], "VII-{$r}")->id;
        }
        $this->bulkStudents($w['school'], $w['year'], $rombelIds, (int) (getenv('PERF_PER_ROMBEL') ?: 35));

        // Sekolah lain: tabel assignment dan rombel lebih besar, dengan sebaran premium (sekolah ke-1 premium tingkat
        // sekolah; tiap rombel ke-5 premium tingkat kelas; tiap siswa ke-10 premium tingkat siswa).
        $otherSchoolIds = [];
        for ($k = 1; $k <= $nOther; $k++) {
            $school = $this->fxSchool("SD Lain {$k}");
            $year = $this->fxAcademicYear($school);
            $ids = [];
            for ($r = 1; $r <= $nRombels; $r++) {
                $ids[] = Rombel::create([
                    'school_id' => $school->id, 'academic_year_id' => $year->id, 'name' => "VII-{$r}", 'grade_level' => 7,
                ])->id;
            }
            $this->bulkStudents($school, $year, $ids, $noisePerRombel);

            DB::table('rombels')->whereIn('id', array_filter($ids, fn ($id, $i) => $i % 5 === 0, ARRAY_FILTER_USE_BOTH))
                ->update(['premium_until' => self::FAR]);
            DB::table('students')->where('school_id', $school->id)->whereRaw('id % 10 = 0')->update(['premium_until' => self::FAR]);
            if ($k === 1) {
                $this->setUntil('schools', $school->id, self::FAR);
            }

            $otherSchoolIds[] = $school->id;
        }

        DB::statement('ANALYZE');

        $total = (int) DB::table('students')->count();
        $totalRombels = (int) DB::table('rombels')->count();
        $inTarget = (int) DB::table('student_class_assignments')->where('status', 'active')
            ->whereIn('rombel_id', $rombelIds)->count();
        $version = (string) (DB::selectOne('SELECT version() AS v')->v ?? '?');

        $protocolOk = $totalRombels >= 3000 && $total >= 10000;

        $out = [
            'Probe FEAT-PREM-002, putaran 6 (opsi C: varian yang dikirim = predikat ranking; EXISTS dan subquery sebagai pembanding).',
            "PostgreSQL: {$version}",
            'Protokol reviewer (minimal 3.000 rombel dan 10.000 siswa): ' . ($protocolOk ? 'TERPENUHI' : 'TIDAK TERPENUHI (skala diubah lewat env)') . '.',
            "Data: {$total} siswa, {$totalRombels} rombel, " . (count($otherSchoolIds) + 1) . " sekolah; angkatan sasaran: {$inTarget} kandidat ({$nRombels} rombel grade 7); {$runs} pengulangan; median / p95 dalam ms.",
        ];

        $scenarios = [
            'Tingkat siswa (separuh siswa sasaran premium)' => function () use ($w, $rombelIds) {
                $this->setUntil('schools', $w['school']->id, null);
                DB::table('rombels')->whereIn('id', $rombelIds)->update(['premium_until' => null]);
                DB::table('students')->where('school_id', $w['school']->id)->update(['premium_until' => null]);
                DB::table('students')->where('school_id', $w['school']->id)->whereRaw('id % 2 = 0')->update(['premium_until' => self::FAR]);
            },
            'Tingkat kelas (separuh rombel sasaran premium)' => function () use ($w, $rombelIds) {
                $this->setUntil('schools', $w['school']->id, null);
                DB::table('students')->where('school_id', $w['school']->id)->update(['premium_until' => null]);
                DB::table('rombels')->whereIn('id', $rombelIds)->update(['premium_until' => null]);
                DB::table('rombels')->whereIn('id', array_slice($rombelIds, 0, intdiv(count($rombelIds), 2)))->update(['premium_until' => self::FAR]);
            },
            'Tingkat sekolah (sekolah sasaran premium)' => function () use ($w, $rombelIds) {
                DB::table('students')->where('school_id', $w['school']->id)->update(['premium_until' => null]);
                DB::table('rombels')->whereIn('id', $rombelIds)->update(['premium_until' => null]);
                $this->setUntil('schools', $w['school']->id, self::FAR);
            },
        ];

        $only = array_values(array_filter(array_map('trim', explode(',', strtolower((string) getenv('PERF_SCENARIOS'))))));
        if ($only !== []) {
            $scenarios = array_filter(
                $scenarios,
                fn ($label) => in_array(strtolower(explode(' ', $label)[1] ?? ''), $only, true),
                ARRAY_FILTER_USE_KEY
            );
        }

        if ($scenarios === []) {
            $this->fail('PERF_SCENARIOS tidak cocok dengan siswa, kelas, atau sekolah.');
        }

        $verdicts = [];
        $lastClassPlans = null;

        foreach ($scenarios as $label => $setup) {
            $setup();
            $this->setUntil('students', $w['student']->id, self::FAR); // penonton selalu premium
            DB::statement('ANALYZE students');
            DB::statement('ANALYZE rombels');

            $sId = $w['school']->id;
            $yId = $w['year']->id;

            // Kesetaraan hasil pada data berskala besar (bukan hanya statistik waktu).
            $plain = $this->angkatanQuery($sId, $yId, 'none')->get()->count();
            $existsRows = $this->angkatanQuery($sId, $yId, 'exists')->get()->pluck('student_id')->all();
            $subqRows = $this->angkatanQuery($sId, $yId, 'subquery')->get()->pluck('student_id')->all();
            $shipRows = $this->angkatanQuery($sId, $yId, 'ranking')->get()->pluck('student_id')->all();
            $this->assertSame($existsRows, $shipRows, "{$label}: hasil predikat ranking (C) dan EXISTS harus identik");
            $this->assertSame($subqRows, $shipRows, "{$label}: hasil predikat ranking (C) dan subquery harus identik");

            [$httpTeacher, $httpTeacherP95] = $this->stats(fn () => $this->api('GET', '/api/v1/rankings/angkatan?per_page=100', $w['teacher'])->assertStatus(200), $runs);
            [$httpStudent, $httpStudentP95] = $this->stats(fn () => $this->api('GET', '/api/v1/rankings/angkatan?per_page=100', $w['studentUser'])->assertStatus(200), $runs);

            [$sqlNone, $sqlNoneP95] = $this->stats(fn () => $this->angkatanQuery($sId, $yId, 'none')->get(), $runs);
            [$sqlExists, $sqlExistsP95] = $this->stats(fn () => $this->angkatanQuery($sId, $yId, 'exists')->get(), $runs);
            [$sqlSubq, $sqlSubqP95] = $this->stats(fn () => $this->angkatanQuery($sId, $yId, 'subquery')->get(), $runs);
            [$sqlShip, $sqlShipP95] = $this->stats(fn () => $this->angkatanQuery($sId, $yId, 'ranking')->get(), $runs);

            $sqlAdded = round($sqlShip - $sqlNone, 2);
            $httpAdded = round($httpStudent - $httpTeacher, 2);
            $sqlOk = $sqlAdded <= 10 || $sqlShip <= 2 * $sqlNone;
            $httpOk = $httpAdded <= 20;
            // Kegagalan KECIL (batas ditetapkan sebelum mengukur): SQL tambahan <= +15 ms atau <= 3 kali dasar,
            // tambahan HTTP <= +30 ms, HTTP Student < 60 ms. Di luar itu: signifikan.
            $small = ($sqlAdded <= 15 || $sqlShip <= 3 * $sqlNone) && $httpAdded <= 30 && $httpStudent < 60;

            $verdicts[$label] = ['sql_ok' => $sqlOk, 'http_ok' => $httpOk, 'http_student' => $httpStudent, 'small' => $small];

            $out[] = '';
            $out[] = "== {$label} (baris angkatan tanpa saringan: {$plain}; lolos saringan, maks 100: " . count($shipRows) . ')';
            $out[] = "SQL   tanpa saringan: {$sqlNone} / {$sqlNoneP95} | C DIKIRIM (predikat ranking): {$sqlShip} / {$sqlShipP95} | EXISTS (pembanding): {$sqlExists} / {$sqlExistsP95} | SUBQUERY (pembanding): {$sqlSubq} / {$sqlSubqP95} | tambahan C: {$sqlAdded} ms (" . ($sqlNone > 0 ? round($sqlShip / $sqlNone, 2) : '-') . ' kali)';
            $out[] = "HTTP  Teacher (tanpa saringan): {$httpTeacher} / {$httpTeacherP95} | Student premium (saringan C): {$httpStudent} / {$httpStudentP95} | tambahan: {$httpAdded} ms";
            $out[] = "RINGKAS|{$label}|sql_none={$sqlNone}|sql_c={$sqlShip}|sql_exists={$sqlExists}|sql_subquery={$sqlSubq}|sql_tambahan_c={$sqlAdded}|http_teacher={$httpTeacher}|http_student={$httpStudent}|http_tambahan={$httpAdded}|http_student_p95={$httpStudentP95}";
            $out[] = 'Ambang: SQL ' . ($sqlOk ? 'TERPENUHI' : 'TIDAK terpenuhi') . ' (maks +10 ms atau 2 kali dasar); HTTP ' . ($httpOk ? 'TERPENUHI' : 'TIDAK terpenuhi') . ' (maks +20 ms); kegagalan ' . (($sqlOk && $httpOk && $httpStudent < 50) ? 'tidak ada' : ($small ? 'KECIL' : 'SIGNIFIKAN'));

            if (str_starts_with($label, 'Tingkat kelas')) {
                $lastClassPlans = [
                    $this->explain($this->angkatanQuery($sId, $yId, 'none')),
                    $this->explain($this->angkatanQuery($sId, $yId, 'ranking')),
                    $this->explain($this->angkatanQuery($sId, $yId, 'exists')),
                    $this->explain($this->angkatanQuery($sId, $yId, 'subquery')),
                ];
            }
        }

        $allOk = !in_array(false, array_merge(array_column($verdicts, 'sql_ok'), array_column($verdicts, 'http_ok')), true);
        $allUnder50 = max(array_column($verdicts, 'http_student')) < 50;

        $out[] = '';
        $out[] = '== VERDICT AC (7) (ambang Pemilik): ' . ($allOk
            ? 'TERPENUHI pada ketiga tingkat.'
            : ($allUnder50
                ? 'DI ATAS ambang pada sedikitnya satu tingkat, tetapi HTTP Student < 50 ms pada semua tingkat: JANGAN optimalkan lagi; tulis angkanya sebagai keputusan yang perlu disahkan Pemilik.'
                : 'DI ATAS ambang dan HTTP Student >= 50 ms pada sedikitnya satu tingkat: laporkan ke Pemilik.'));

        if ($lastClassPlans) {
            foreach (['TANPA saringan', 'C DIKIRIM (predikat ranking)', 'EXISTS berkorelasi (pembanding)', 'SUBQUERY tak-berkorelasi (pembanding)'] as $i => $title) {
                $out[] = '';
                $out[] = "== EXPLAIN (ANALYZE, BUFFERS) tingkat kelas: {$title}";
                array_push($out, ...$lastClassPlans[$i]);
            }
        }

        $path = storage_path(basename((string) (getenv('PERF_OUT') ?: 'perf-prem-002.txt')));
        file_put_contents($path, implode(PHP_EOL, $out) . PHP_EOL);
        fwrite(STDERR, PHP_EOL . implode(PHP_EOL, array_slice($out, 0, 24)) . PHP_EOL . "Hasil lengkap: {$path}" . PHP_EOL);

        $this->assertFileExists($path);
    }
}
