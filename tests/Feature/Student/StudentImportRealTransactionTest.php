<?php

namespace Tests\Feature\Student;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\QrToken;
use App\Models\Rombel;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassAssignment;
use App\Models\Teacher;
use App\Models\TeacherClassAssignment;
use App\Models\User;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Tests\TestCase;

// FEAT-ADMIN-002b (HANDOFF 5.1 butir 5): import all-or-nothing pada PostgreSQL SUNGGUHAN. Berbeda dengan test lain,
// kelas ini TIDAK dibungkus transaksi RefreshDatabase ($connectionsToTransact kosong): BEGIN, ROLLBACK, dan COMMIT di
// StudentImportService::commit() benar-benar terjadi, begitu pula dua proses PHP yang bersaing.
//
// KEBERSIHAN: data di-commit sungguhan, jadi setUp DAN tearDown mengosongkan tabel (TRUNCATE ... CASCADE) supaya
// test lain pada suite yang sama tidak melihat sisa data. Hanya jalan di PostgreSQL.
//
// STATUS EKSEKUSI: lihat docs/team-log/FEAT-ADMIN-002.md.
class StudentImportRealTransactionTest extends TestCase
{
    use RefreshDatabase;

    protected $connectionsToTransact = [];

    protected Rombel $rombel;
    protected User $teacher;
    protected User $sa;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Hanya untuk PostgreSQL.');
        }

        $this->kosongkan();

        $school = School::create(['name' => 'SD Real']);
        $year = AcademicYear::create([
            'school_id' => $school->id, 'name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true,
        ]);
        $this->rombel = Rombel::create(['school_id' => $school->id, 'academic_year_id' => $year->id, 'name' => 'VII-A', 'grade_level' => 7]);

        $this->teacher = User::create(['role' => 'teacher', 'username' => '199001012020121001', 'password' => 'secret']);
        $t = Teacher::create([
            'user_id' => $this->teacher->id, 'school_id' => $school->id, 'fullname' => 'Bu Guru',
            'nip' => '199001012020121001', 'gender' => 'perempuan', 'status' => 'active',
        ]);
        TeacherClassAssignment::create([
            'teacher_id' => $t->id, 'school_id' => $school->id, 'academic_year_id' => $year->id, 'rombel_id' => $this->rombel->id, 'is_active' => true,
        ]);
        $this->sa = User::create(['role' => 'super_admin', 'username' => 'sa-real', 'password' => 'secret']);
    }

    protected function tearDown(): void
    {
        try {
            if (DB::connection()->getDriverName() === 'pgsql') {
                $this->kosongkan();
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function kosongkan(): void
    {
        DB::statement('TRUNCATE TABLE audit_logs, import_batches, qr_tokens, student_class_assignments, teacher_class_assignments, '
            . 'students, teachers, headmasters, rombels, academic_years, users, schools RESTART IDENTITY CASCADE');
    }

    protected function xlsx(array $rows): UploadedFile
    {
        $export = new class($rows) implements FromArray, WithHeadings {
            public function __construct(private array $rows) {}
            public function array(): array { return $this->rows; }
            public function headings(): array { return ['Nama Lengkap', 'NISN', 'Gender']; }
        };
        $path = 'test-imports/' . uniqid('real_', true) . '.xlsx';
        Excel::store($export, $path, 'local');

        return new UploadedFile(storage_path('app/' . $path), 'siswa.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    protected function commit(User $user, array $rows)
    {
        $token = auth('api')->login($user);

        return $this->withHeaders(['Accept' => 'application/json', 'Authorization' => "Bearer {$token}"])
            ->post('/api/v1/student-imports/commit', ['file' => $this->xlsx($rows), 'rombel_id' => $this->rombel->id]);
    }

    protected function jumlah(): array
    {
        return [
            'users'       => User::where('role', 'student')->count(),
            'students'    => Student::count(),
            'qr_tokens'   => QrToken::count(),
            'assignments' => StudentClassAssignment::count(),
            'audit_logs'  => AuditLog::count(),
        ];
    }

    protected function nol(): array
    {
        return ['users' => 0, 'students' => 0, 'qr_tokens' => 0, 'assignments' => 0, 'audit_logs' => 0];
    }

    /** @test */
    public function test_ini_berjalan_di_luar_transaksi_pembungkus(): void
    {
        $this->assertSame(0, DB::transactionLevel());
    }

    /** @test */
    public function rollback_nyata_satu_baris_bisnis_gagal_nol_baris_tersimpan_teacher_dan_super_admin(): void
    {
        // Siswa yang sudah ada di rombel ini => baris ke-3 duplicate_assignment; dua baris lain valid.
        $existing = User::create(['role' => 'student', 'username' => '0000000011', 'password' => 'secret']);
        $s = Student::create(['user_id' => $existing->id, 'school_id' => $this->rombel->school_id, 'fullname' => 'Ada', 'nisn' => '0000000011', 'gender' => 'laki-laki', 'poin' => 0, 'status' => 'active']);
        StudentClassAssignment::create(['student_id' => $s->id, 'school_id' => $this->rombel->school_id, 'rombel_id' => $this->rombel->id, 'academic_year_id' => $this->rombel->academic_year_id, 'status' => 'active']);
        $awal = $this->jumlah();

        foreach ([$this->teacher, $this->sa] as $user) {
            $res = $this->commit($user, [['Satu', '0000000001', 'laki-laki'], ['Dua', '0000000002', 'perempuan'], ['Dup', '0000000011', 'laki-laki']])->assertStatus(200);

            $this->assertFalse($res->json('data.committed'));
            $this->assertSame('duplicate_assignment', $res->json('data.errors.0.code'));
            $this->assertSame($awal, $this->jumlah(), 'rollback sungguhan: tidak ada User, Student, QR, assignment, audit baru');
            $this->assertSame(0, DB::transactionLevel(), 'transaksi tidak tertinggal terbuka');
        }

        // Dibuktikan bukan karena data tak pernah ditulis: file valid sesudahnya tersimpan penuh.
        $ok = $this->commit($this->sa, [['Satu', '0000000001', 'laki-laki'], ['Dua', '0000000002', 'perempuan']])->assertStatus(200);
        $this->assertTrue($ok->json('data.committed'));
        $this->assertSame($awal['students'] + 2, Student::count());
        $this->assertSame($awal['audit_logs'] + 2, AuditLog::count(), 'audit student_create Super Admin ditulis sesudah commit');
    }

    /** @test */
    public function kegagalan_tak_terduga_di_tengah_baris_rollback_penuh_dan_dilaporkan_per_baris(): void
    {
        $dibuat = 0;
        Student::creating(function () use (&$dibuat) {
            if (++$dibuat === 2) {
                throw new RuntimeException('simulasi gagal tak terduga');
            }
        });

        $res = $this->commit($this->teacher, [['Satu', '0000000001', 'laki-laki'], ['Dua', '0000000002', 'perempuan'], ['Tiga', '0000000003', 'laki-laki']])
            ->assertStatus(200);

        $this->assertFalse($res->json('data.committed'));
        $this->assertSame(0, $res->json('data.successful_rows'));
        $this->assertSame('unexpected_error', $res->json('data.errors.0.code'));
        $this->assertSame(3, $res->json('data.errors.0.row'));
        $this->assertSame($this->nol(), $this->jumlah(), 'baris pertama yang sudah sempat dibuat ikut dibatalkan');
        $this->assertSame(0, DB::transactionLevel());
    }

    /** @test */
    public function kegagalan_saat_commit_transaksi_rollback_penuh_batch_failed_dan_import_berikutnya_normal(): void
    {
        Event::listen(TransactionCommitting::class, function () {
            if (DB::transactionLevel() === 1) {
                throw new RuntimeException('simulasi COMMIT gagal');
            }
        });

        $this->commit($this->sa, [['Satu', '0000000001', 'laki-laki'], ['Dua', '0000000002', 'perempuan']])->assertStatus(500);

        $this->assertSame($this->nol(), $this->jumlah(), 'COMMIT gagal: semua perubahan dibatalkan');
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame('failed', ImportBatch::latest('id')->first()->status);

        // Listener hanya berlaku pada aplikasi test ini; sesudah dicabut, import normal tidak terganggu.
        Event::forget(TransactionCommitting::class);
        $ok = $this->commit($this->sa, [['Satu', '0000000001', 'laki-laki']])->assertStatus(200);
        $this->assertTrue($ok->json('data.committed'));
    }

    /** @test */
    public function dua_commit_bersamaan_nisn_sama_tidak_ada_duplikat_satu_berhasil_yang_lain_ditolak_seluruhnya(): void
    {
        if (!function_exists('proc_open')) {
            $this->markTestSkipped('proc_open tidak tersedia.');
        }

        $rows = [];
        for ($i = 1; $i <= 12; $i++) {
            $rows[] = ['Siswa ' . $i, sprintf('55%08d', $i), $i % 2 ? 'laki-laki' : 'perempuan'];
        }
        $file = $this->xlsx($rows)->getRealPath();

        $dir = storage_path('framework/testing');
        @mkdir($dir, 0777, true);
        $script = $dir . '/child_import_commit_' . uniqid() . '.php';
        file_put_contents($script, <<<'PHP'
<?php
// Proses anak (test FEAT-ADMIN-002b): menjalankan StudentImportService::commit() sebagai pengguna tertentu.
[$_, $base, $userId, $rombelId, $file, $startAt] = $argv;
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Memperlebar jendela transaksi supaya dua proses pasti tumpang tindih.
Illuminate\Support\Facades\Event::listen('eloquent.creating: App\Models\Student', fn () => usleep(120000));
while (microtime(true) < (float) $startAt) { usleep(1000); }
auth('api')->setUser(App\Models\User::findOrFail((int) $userId));
$upload = new Illuminate\Http\UploadedFile($file, 'siswa.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
try {
    $r = $app->make(App\Services\Student\StudentImportService::class)->commit($upload, (int) $rombelId);
    echo json_encode(['ok' => true, 'committed' => $r['committed'], 'codes' => array_values(array_unique(array_column($r['errors'], 'code')))]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'exception' => get_class($e), 'message' => $e->getMessage()]);
}
PHP);

        $startAt = microtime(true) + 4.0;
        $procs = [];
        foreach ([$this->teacher, $this->sa] as $user) {
            $cmd = [PHP_BINARY, $script, base_path(), (string) $user->id, (string) $this->rombel->id, $file, (string) $startAt];
            $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), array_merge(getenv(), ['APP_ENV' => 'testing']));
            $this->assertIsResource($p);
            $procs[] = [$p, $pipes];
        }

        $hasil = [];
        foreach ($procs as [$p, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            proc_close($p);
            $hasil[] = json_decode(trim($out), true) ?? ['ok' => false, 'raw' => $out, 'stderr' => substr($err, 0, 500)];
        }
        @unlink($script);

        foreach ($hasil as $h) {
            $this->assertTrue($h['ok'] ?? false, 'proses anak harus selesai tanpa exception: ' . json_encode($h));
        }
        $berhasil = array_values(array_filter($hasil, fn ($h) => $h['committed']));

        $this->assertCount(1, $berhasil, 'tepat satu commit berhasil; yang lain ditolak seluruhnya: ' . json_encode($hasil));

        // Bukti tumpang tindih (bukan berjalan berurutan): yang kalah menabrak INSERT akun milik pemenang (unexpected_error
        // pada baris pertama) lalu melihat siswa yang sudah tersimpan (duplicate_assignment pada sisanya).
        $ditolak = array_values(array_filter($hasil, fn ($h) => !$h['committed']));
        $this->assertCount(1, $ditolak);
        $this->assertEqualsCanonicalizing(['unexpected_error', 'duplicate_assignment'], $ditolak[0]['codes'], json_encode($hasil));
        $this->assertSame(12, Student::count());
        $this->assertSame(12, StudentClassAssignment::count());
        $this->assertSame(12, QrToken::count());
        $this->assertSame(12, User::where('role', 'student')->count());
        $this->assertSame(12, Student::distinct('nisn')->count('nisn'), 'tidak ada NISN ganda');
        $this->assertSame(0, StudentClassAssignment::select('student_id')->groupBy('student_id')->havingRaw('count(*) > 1')->get()->count());
    }
}
