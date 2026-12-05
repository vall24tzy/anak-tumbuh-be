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

// FEAT-PREM-002 AC (7): performa ranking angkatan dengan penyaringan premium diukur dan dilaporkan.
//
// PROBE, bukan test fungsional: DILEWATI (skipped) kecuali dijalankan dengan RUN_PERF=1, supaya tidak memperlambat suite
// biasa. Isi database uji (RefreshDatabase; JANGAN arahkan ke Supabase) dengan data sintetis lewat insert massal, lalu
// mengukur (a) permintaan HTTP ranking angkatan Teacher (tanpa saringan) dan Student premium (dengan saringan), dan
// (b) query ranking yang sama dengan dan tanpa PremiumResolver::wherePremium(), termasuk EXPLAIN (ANALYZE, BUFFERS).
// Hasil ditulis ke storage/perf-prem-002.txt. Tidak ada assertion batas waktu: angkanya dibaca manusia dan dicatat di
// team log.
//
//   cmd:   set RUN_PERF=1 & php artisan test --filter=RankingPerformanceProbeTest --no-ansi
//   bash:  RUN_PERF=1 php artisan test --filter=RankingPerformanceProbeTest --no-ansi
//   Skala (opsional): PERF_ROMBELS (bawaan 30), PERF_PER_ROMBEL (bawaan 35), PERF_RUNS (bawaan 15).
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP.

class RankingPerformanceProbeTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers;

    private const ID_BASE = 10_000_000; // id eksplisit untuk baris massal supaya tidak bentrok dengan fixture

    private int $next = 0;

    /** Sisipkan $rombels x $perRombel siswa aktif (users + students + assignment) lewat insert massal. */
    private function bulkStudents(School $school, AcademicYear $year, array $rombelIds): void
    {
        $perRombel = (int) (getenv('PERF_PER_ROMBEL') ?: 35);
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

    private function medianMs(callable $fn, int $runs): float
    {
        $fn(); // pemanasan
        $times = [];

        for ($i = 0; $i < $runs; $i++) {
            $t0 = hrtime(true);
            $fn();
            $times[] = (hrtime(true) - $t0) / 1e6;
        }

        sort($times);

        return round($times[intdiv(count($times), 2)], 2);
    }

    /** Query yang sama dengan RankingService::baseQuery() untuk angkatan, ditambah saringan premium bila diminta. */
    private function angkatanQuery(int $schoolId, int $yearId, bool $filter)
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

        if ($filter) {
            app(PremiumResolver::class)->wherePremium($query, 'students', $this->t());
        }

        return $query;
    }

    /** @test */
    public function ukur_ranking_angkatan_dengan_dan_tanpa_penyaringan_premium(): void
    {
        if (getenv('RUN_PERF') !== '1') {
            $this->markTestSkipped('Probe performa: jalankan dengan RUN_PERF=1 (lihat catatan di berkas ini dan team log FEAT-PREM-002).');
        }

        $this->freezeNow();
        $this->seed(GamificationLevelSeeder::class);

        $nRombels = (int) (getenv('PERF_ROMBELS') ?: 30);
        $runs = (int) (getenv('PERF_RUNS') ?: 15);

        // Sekolah sasaran (grade 7) + penonton Student dan Teacher lewat fixture (id kecil).
        $w = $this->world();
        $rombelIds = [$w['rombel']->id];
        for ($r = 2; $r <= $nRombels; $r++) {
            $rombelIds[] = $this->fxRombel($w['school'], $w['year'], "VII-{$r}")->id;
        }

        // Sekolah pengganggu (grade 8) supaya tabel assignment lebih besar dari data sasaran.
        $noise = $this->fxSchool('SD Pengganggu');
        $noiseYear = $this->fxAcademicYear($noise);
        $noiseRombels = [];
        for ($r = 1; $r <= $nRombels * 2; $r++) {
            $noiseRombels[] = Rombel::create([
                'school_id' => $noise->id, 'academic_year_id' => $noiseYear->id, 'name' => "VIII-{$r}", 'grade_level' => 8,
            ])->id;
        }

        $this->bulkStudents($w['school'], $w['year'], $rombelIds);
        $this->bulkStudents($noise, $noiseYear, $noiseRombels);
        DB::statement('ANALYZE');

        $total = (int) DB::table('students')->count();
        $inTarget = (int) DB::table('students')->where('school_id', $w['school']->id)->count();
        $far = '2099-12-31 23:59:59';
        $out = ["Probe FEAT-PREM-002: {$total} siswa total, {$inTarget} di sekolah sasaran ({$nRombels} rombel grade 7), {$runs} pengulangan, median (ms)."];

        $scenarios = [
            'P1 semua premium (tingkat sekolah)' => function () use ($w, $far) {
                $this->setUntil('schools', $w['school']->id, $far);
            },
            'P2 separuh premium (tingkat siswa)' => function () use ($w, $far) {
                $this->setUntil('schools', $w['school']->id, null);
                DB::table('students')->where('school_id', $w['school']->id)->whereRaw('id % 2 = 0')->update(['premium_until' => $far]);
            },
            'P3 separuh rombel premium (tingkat kelas)' => function () use ($w, $rombelIds, $far) {
                DB::table('students')->where('school_id', $w['school']->id)->update(['premium_until' => null]);
                DB::table('rombels')->whereIn('id', array_slice($rombelIds, 0, intdiv(count($rombelIds), 2)))->update(['premium_until' => $far]);
            },
        ];

        foreach ($scenarios as $label => $setup) {
            $setup();
            $this->setUntil('students', $w['student']->id, $far); // penonton selalu premium

            $teacherHttp = $this->medianMs(fn () => $this->api('GET', '/api/v1/rankings/angkatan?per_page=100', $w['teacher'])->assertStatus(200), $runs);
            $studentHttp = $this->medianMs(fn () => $this->api('GET', '/api/v1/rankings/angkatan?per_page=100', $w['studentUser'])->assertStatus(200), $runs);

            $sqlPlain = $this->medianMs(fn () => $this->angkatanQuery($w['school']->id, $w['year']->id, false)->get(), $runs);
            $sqlFilter = $this->medianMs(fn () => $this->angkatanQuery($w['school']->id, $w['year']->id, true)->get(), $runs);

            $rowsFiltered = $this->angkatanQuery($w['school']->id, $w['year']->id, true)->get()->count();

            $out[] = '';
            $out[] = "== {$label}";
            $out[] = "HTTP  Teacher (tanpa saringan): {$teacherHttp} ms | Student premium (dengan saringan): {$studentHttp} ms";
            $out[] = "SQL   tanpa saringan: {$sqlPlain} ms | dengan saringan: {$sqlFilter} ms | baris lolos (maks 100): {$rowsFiltered}";
        }

        // Rencana eksekusi untuk skenario terakhir (P3), dengan dan tanpa saringan.
        foreach ([false, true] as $filter) {
            $q = $this->angkatanQuery($w['school']->id, $w['year']->id, $filter);
            $plan = DB::select('EXPLAIN (ANALYZE, BUFFERS) ' . $q->toSql(), $q->getBindings());
            $out[] = '';
            $out[] = '== EXPLAIN (ANALYZE, BUFFERS) ' . ($filter ? 'DENGAN' : 'TANPA') . ' saringan premium (skenario P3)';
            foreach ($plan as $row) {
                $out[] = (string) (((array) $row)['QUERY PLAN'] ?? '');
            }
        }

        $path = storage_path('perf-prem-002.txt');
        file_put_contents($path, implode(PHP_EOL, $out) . PHP_EOL);
        fwrite(STDERR, PHP_EOL . implode(PHP_EOL, array_slice($out, 0, 14)) . PHP_EOL . "Hasil lengkap: {$path}" . PHP_EOL);

        $this->assertFileExists($path);
    }
}
