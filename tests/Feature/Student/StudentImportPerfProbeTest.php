<?php

namespace Tests\Feature\Student;

use App\Models\AcademicYear;
use App\Models\Rombel;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassAssignment;
use App\Models\Teacher;
use App\Models\TeacherClassAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

// FEAT-ADMIN-002b: probe performa import Student (OPEN-02). DILEWATI bawaan; jalankan dengan RUN_PERF=1.
//
// STATUS: BELUM TERUKUR. Berkas ini tidak berisi angka. Angka yang sah hanya dari lingkungan yang setara
// Production (Preview Vercel + Supabase), bukan dari SQLite/PostgreSQL lokal atau sandbox. Hasil lokal hanya
// membuktikan probe berjalan, bukan memenuhi OPEN-02.
//
// Cara: RUN_PERF=1 php artisan test --filter=StudentImportPerfProbeTest
// Keluaran ke STDERR: waktu dan HTTP status preview/commit untuk 200 baris valid dan 200 baris dengan kesalahan.
// Tidak ada assertion batas waktu: keputusan menurunkan MAX_ROWS ke 100 ada pada Anda setelah angka ada.
class StudentImportPerfProbeTest extends TestCase
{
    use RefreshDatabase;

    private const ROWS = 200;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('RUN_PERF') !== '1') {
            $this->markTestSkipped('Probe performa: set RUN_PERF=1 untuk menjalankan. BELUM TERUKUR.');
        }

        set_time_limit(0);
    }

    public function test_probe_200_baris_valid_preview_dan_commit(): void
    {
        [$user, $rombel] = $this->fixture();
        $rows = [];
        for ($i = 1; $i <= self::ROWS; $i++) {
            $rows[] = ['Siswa Perf ' . $i, $this->nisn($i), $i % 2 ? 'laki-laki' : 'perempuan'];
        }

        $p = $this->ukur(fn () => $this->kirim('preview', $user, $rombel->id, $rows));
        $this->lapor('preview 200 baris valid', $p);
        $this->assertTrue($p['res']->json('data.can_commit'), 'File valid harus can_commit=true');

        $c = $this->ukur(fn () => $this->kirim('commit', $user, $rombel->id, $rows));
        $this->lapor('commit 200 baris valid', $c);
        $this->assertTrue($c['res']->json('data.committed'));
        $this->assertSame(self::ROWS, Student::count());
    }

    public function test_probe_200_baris_dengan_kesalahan_preview_dan_commit(): void
    {
        [$user, $rombel] = $this->fixture();

        // Baris ganjil valid; baris genap = NISN yang sudah punya assignment aktif di rombel yang sama (duplicate_assignment).
        $rows = [];
        for ($i = 1; $i <= self::ROWS; $i++) {
            if ($i % 2 === 0) {
                $this->siswaAda($this->nisn($i), $rombel);
            }
            $rows[] = ['Siswa Perf ' . $i, $this->nisn($i), 'laki-laki'];
        }
        $sebelum = Student::count();

        $p = $this->ukur(fn () => $this->kirim('preview', $user, $rombel->id, $rows));
        $this->lapor('preview 200 baris, 100 bermasalah', $p);
        $this->assertFalse($p['res']->json('data.can_commit'));

        $c = $this->ukur(fn () => $this->kirim('commit', $user, $rombel->id, $rows));
        $this->lapor('commit 200 baris, 100 bermasalah', $c);
        $this->assertFalse($c['res']->json('data.committed'));
        $this->assertSame($sebelum, Student::count(), 'Ditolak seluruhnya: tidak boleh ada siswa baru');
    }

    // ------------------------------------------------------------------ helper

    private function fixture(): array
    {
        $school = School::create(['name' => 'SD Perf']);
        $year = AcademicYear::create([
            'school_id' => $school->id, 'name' => '2026/2027', 'start_date' => '2026-07-01',
            'end_date' => '2027-06-30', 'is_active' => true,
        ]);
        $rombel = Rombel::create(['school_id' => $school->id, 'academic_year_id' => $year->id, 'name' => 'VII-A', 'grade_level' => 7]);

        $user = User::create(['role' => 'teacher', 'username' => '199001012020121099', 'password' => 'secret']);
        $teacher = Teacher::create([
            'user_id' => $user->id, 'school_id' => $school->id, 'fullname' => 'Guru Perf',
            'nip' => '199001012020121099', 'gender' => 'perempuan', 'status' => 'active',
        ]);
        TeacherClassAssignment::create([
            'teacher_id' => $teacher->id, 'school_id' => $school->id,
            'academic_year_id' => $year->id, 'rombel_id' => $rombel->id, 'is_active' => true,
        ]);

        return [$user, $rombel];
    }

    private function nisn(int $i): string
    {
        return str_pad((string) (5000000000 + $i), 10, '0', STR_PAD_LEFT);
    }

    private function siswaAda(string $nisn, Rombel $rombel): void
    {
        $user = User::create(['role' => 'student', 'username' => $nisn, 'password' => 'secret']);
        $student = Student::create([
            'user_id' => $user->id, 'school_id' => $rombel->school_id, 'fullname' => 'Siswa ' . $nisn,
            'nisn' => $nisn, 'gender' => 'laki-laki', 'poin' => 0, 'status' => 'active',
        ]);
        StudentClassAssignment::create([
            'student_id' => $student->id, 'school_id' => $rombel->school_id, 'rombel_id' => $rombel->id,
            'academic_year_id' => $rombel->academic_year_id, 'status' => 'active',
        ]);
    }

    private function kirim(string $aksi, User $user, int $rombelId, array $rows)
    {
        $export = new class($rows) implements FromArray, WithHeadings {
            public function __construct(private array $rows) {}
            public function array(): array { return $this->rows; }
            public function headings(): array { return ['Nama Lengkap', 'NISN', 'Gender']; }
        };
        $path = 'test-imports/' . uniqid('perf_', true) . '.xlsx';
        Excel::store($export, $path, 'local');
        $file = new UploadedFile(storage_path('app/' . $path), 'siswa.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $token = auth('api')->login($user);

        return $this->withHeaders(['Accept' => 'application/json', 'Authorization' => "Bearer {$token}"])
            ->post("/api/v1/student-imports/{$aksi}", ['file' => $file, 'rombel_id' => $rombelId]);
    }

    private function ukur(callable $fn): array
    {
        $t = microtime(true);
        $res = $fn();

        return ['res' => $res, 'detik' => microtime(true) - $t];
    }

    private function lapor(string $label, array $r): void
    {
        fwrite(STDERR, sprintf("[PERF] %s: %.2f detik, HTTP %d (BUKAN angka Preview/Supabase kecuali dijalankan di sana)\n",
            $label, $r['detik'], $r['res']->getStatusCode()));
    }
}
