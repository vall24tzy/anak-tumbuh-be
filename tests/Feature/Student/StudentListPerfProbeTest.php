<?php

namespace Tests\Feature\Student;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

/**
 * FEAT-ADMIN-004: probe waktu GET /students (Super Admin) pada 10.000 siswa sintetis. DILEWATI kecuali RUN_PERF=1.
 * Tidak menguji ambang waktu (bergantung mesin); hanya mencetak median dan p95.
 */
class StudentListPerfProbeTest extends TestCase
{
    use PremiumTestHelpers;
    use RefreshDatabase;

    private const SCHOOLS = 20;
    private const ROMBELS = 20;
    private const PER_ROMBEL = 25;
    private const RUNS = 30;

    /** @test */
    public function ukur_waktu_daftar_siswa_10000(): void
    {
        if (!getenv('RUN_PERF')) {
            $this->markTestSkipped('Probe performa; jalankan dengan RUN_PERF=1.');
        }

        $this->freezeNow();
        $sa = $this->fxSuperAdmin();
        [$schoolId, $rombelId] = $this->seedBulk();
        DB::statement('ANALYZE');

        $cases = [
            'tanpa filter'           => '',
            'halaman jauh (500)'     => 'page=500',
            'per_page=100'           => 'per_page=100',
            'school_id'              => "school_id={$schoolId}",
            'rombel_id'              => "rombel_id={$rombelId}",
            'q nama'                 => 'q=rahma',
            'q NISN'                 => 'q=100012',
            'q tanpa hasil'          => 'q=zzzzzz',
            'premium=active'         => 'premium=active',
            'premium=inactive'       => 'premium=inactive',
            'premium=inactive jauh'  => 'premium=inactive&page=300',
            'q + premium=inactive'   => 'q=rahma&premium=inactive',
            'school_id+q+premium'    => "school_id={$schoolId}&q=rahma&premium=inactive",
        ];

        $lines = [];
        $lines[] = sprintf('%-24s %8s %9s %9s', 'kasus', 'total', 'median ms', 'p95 ms');

        foreach ($cases as $label => $query) {
            $times = [];

            for ($i = 0; $i < self::RUNS; $i++) {
                $start = hrtime(true);
                $r = $this->api('GET', "/api/v1/students?{$query}", $sa);
                $times[] = (hrtime(true) - $start) / 1e6;
                $r->assertOk();
            }

            sort($times);
            $lines[] = sprintf(
                '%-24s %8d %9.1f %9.1f',
                $label,
                $r->json('meta.total'),
                ($times[self::RUNS / 2 - 1] + $times[self::RUNS / 2]) / 2,
                $times[(int) ceil(self::RUNS * 0.95) - 1],
            );
        }

        fwrite(STDERR, "\n" . implode("\n", $lines) . "\n");
    }

    /** 20 sekolah x 20 rombel x 25 siswa = 10.000 siswa (bulk insert). @return array{0: int, 1: int} */
    private function seedBulk(): array
    {
        $password = Hash::make('x');
        $future = '2027-12-31 00:00:00';
        $past = '2026-01-01 00:00:00';
        $names = ['Andi Saputra', 'Budi Santoso', 'Citra Lestari', 'Dewi Anggraini', 'Eka Rahmawati', 'Fajar Nugraha', 'Gita Permata', 'Hadi Wijaya'];
        $n = 0;
        $plainSchool = $firstRombel = null;

        for ($s = 0; $s < self::SCHOOLS; $s++) {
            $school = $this->fxSchool("Sekolah {$s}");
            $year = $this->fxAcademicYear($school);
            if ($s === 1) {
                $plainSchool = $school->id; // sekolah tanpa premium tingkat sekolah
            }

            if ($s === 0) {
                $this->setUntil('schools', $school->id, $future);
            }

            for ($r = 0; $r < self::ROMBELS; $r++) {
                $rombel = $this->fxRombel($school, $year, "R{$r}");
                $firstRombel ??= $rombel->id;

                if ($r % 10 === 1) {
                    $this->setUntil('rombels', $rombel->id, $future);
                }

                $users = [];
                for ($i = 0; $i < self::PER_ROMBEL; $i++) {
                    $users[] = ['role' => 'student', 'username' => (string) (1000000 + $n + $i), 'password' => $password];
                }
                DB::table('users')->insert($users);
                $userIds = DB::table('users')->whereIn('username', array_column($users, 'username'))->pluck('id', 'username');

                $students = [];
                foreach ($users as $i => $u) {
                    $students[] = [
                        'user_id' => $userIds[$u['username']], 'school_id' => $school->id,
                        'fullname' => $names[($n + $i) % count($names)] . ' ' . ($n + $i), 'nisn' => $u['username'],
                        'gender' => 'laki-laki', 'poin' => 0, 'status' => 'active',
                        'premium_until' => ($n + $i) % 10 === 0 ? $future : (($n + $i) % 10 === 1 ? $past : null),
                    ];
                }
                DB::table('students')->insert($students);
                $studentIds = DB::table('students')->whereIn('nisn', array_column($students, 'nisn'))->pluck('id');

                DB::table('student_class_assignments')->insert($studentIds->map(fn ($id) => [
                    'student_id' => $id, 'school_id' => $school->id, 'rombel_id' => $rombel->id,
                    'academic_year_id' => $year->id, 'status' => 'active',
                ])->all());

                $n += self::PER_ROMBEL;
            }
        }

        return [$plainSchool, $firstRombel];
    }
}
