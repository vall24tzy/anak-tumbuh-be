<?php

namespace Tests\Feature\Student;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\QrToken;
use App\Models\Rombel;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Mockery;
use Tests\Concerns\CreatesSchoolFixtures;
use Tests\TestCase;

// FEAT-TEST-002 (temuan T-6 FEAT-REVIEW-001): audit `student_create` (FEAT-ADMIN-002, keputusan pemilik A, IMP-AON-01).
//   - penulisan audit yang GAGAL tidak menggagalkan pembuatan siswa (POST /students dan import commit, Super Admin);
//   - tidak ada audit untuk Teacher (satu pun upaya penulisan);
//   - pada import, audit ditulis SESUDAH commit batch (tidak di dalam transaksi) dan tidak ditulis bila batch ditolak.
// Kegagalan audit disimulasikan dari test (listener model `creating` yang melempar), bukan lewat perubahan kode aplikasi.
//
// STATUS EKSEKUSI: lihat docs/team-log/FEAT-TEST-002.md.
class StudentCreateAuditNonBlockingTest extends TestCase
{
    use RefreshDatabase, CreatesSchoolFixtures;

    private School $school;
    private Rombel $rombel;
    private User $sa;
    private User $guru;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = $this->fxSchool('SD Audit');
        $year = $this->fxAcademicYear($this->school);
        $this->rombel = $this->fxRombel($this->school, $year, 'VII-A');
        $this->guru = $this->fxTeacher($this->school, '8001');
        $this->fxTeacherAssignment($this->guru->teacher, $this->rombel);
        $this->sa = $this->fxSuperAdmin('sa_t002_audit');
    }

    protected function tearDown(): void
    {
        AuditLog::flushEventListeners();

        parent::tearDown();
    }

    private function h(User $user): array
    {
        return ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . auth('api')->login($user)];
    }

    private function xlsx(array $rows): UploadedFile
    {
        $export = new class($rows) implements FromArray, WithHeadings {
            public function __construct(private array $rows) {}
            public function array(): array { return $this->rows; }
            public function headings(): array { return ['Nama Lengkap', 'NISN', 'Gender']; }
        };
        $path = 'test-imports/' . uniqid('t002_', true) . '.xlsx';
        Excel::store($export, $path, 'local');

        return new UploadedFile(storage_path('app/' . $path), 'siswa.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function create(User $user, string $nisn)
    {
        return $this->withHeaders($this->h($user))->postJson('/api/v1/students', [
            'rombel_id' => $this->rombel->id, 'name' => 'Siswa ' . $nisn, 'nisn' => $nisn, 'gender' => 'perempuan',
        ]);
    }

    private function commit(User $user, array $rows)
    {
        return $this->withHeaders($this->h($user))->post('/api/v1/student-imports/commit', [
            'file' => $this->xlsx($rows), 'rombel_id' => $this->rombel->id,
        ]);
    }

    private function auditGagal(): void
    {
        AuditLog::creating(function () {
            throw new \RuntimeException('audit gagal (simulasi test)');
        });
    }

    /** Catat tiap upaya penulisan audit: [kedalaman transaksi, jumlah Student yang sudah tersimpan]. */
    private function catatUpaya(array &$upaya): void
    {
        AuditLog::creating(function () use (&$upaya) {
            $upaya[] = [DB::transactionLevel(), Student::count()];
        });
    }

    private function assertWarningAuditGagal(int $kali): void
    {
        Log::shouldHaveReceived('warning')
            ->with('audit_logs write failed (non-blocking)', Mockery::type('array'))
            ->times($kali);
    }

    /** @test */
    public function super_admin_post_students_audit_gagal_siswa_tetap_dibuat_201(): void
    {
        Log::spy();
        $this->auditGagal();

        $this->create($this->sa, '0081110001')->assertStatus(201)->assertJsonPath('data.nisn', '0081110001');

        $student = Student::where('nisn', '0081110001')->first();
        $this->assertNotNull($student);
        $this->assertSame(1, StudentClassAssignment::where('student_id', $student->id)->where('status', 'active')->count());
        $this->assertSame(1, QrToken::where('student_id', $student->id)->count());
        $this->assertSame(0, AuditLog::count(), 'audit memang gagal tertulis');
        $this->assertWarningAuditGagal(1);
    }

    /** @test */
    public function super_admin_import_commit_audit_gagal_import_tetap_berhasil(): void
    {
        Log::spy();
        $this->auditGagal();

        $res = $this->commit($this->sa, [
            ['Ani', '0081120001', 'perempuan'], ['Budi', '0081120002', 'laki-laki'], ['Citra', '0081120003', 'perempuan'],
        ])->assertStatus(200);

        $this->assertTrue($res->json('data.committed'));
        $this->assertSame(3, $res->json('data.successful_rows'));
        $this->assertSame([], $res->json('data.errors'));
        $this->assertSame(3, Student::where('school_id', $this->school->id)->count());
        $this->assertSame(3, StudentClassAssignment::where('rombel_id', $this->rombel->id)->where('status', 'active')->count());
        $this->assertSame('done', ImportBatch::find($res->json('data.batch_id'))->status);
        $this->assertSame(0, AuditLog::count());
        $this->assertWarningAuditGagal(3);
    }

    /** @test */
    public function teacher_post_students_dan_import_tanpa_satu_pun_upaya_audit(): void
    {
        $upaya = [];
        $this->catatUpaya($upaya);

        $this->create($this->guru, '0081130001')->assertStatus(201);
        $this->commit($this->guru, [['Ani', '0081130002', 'perempuan'], ['Budi', '0081130003', 'laki-laki']])
            ->assertStatus(200)->assertJsonPath('data.committed', true);

        $this->assertSame(3, Student::where('school_id', $this->school->id)->count());
        $this->assertSame([], $upaya, 'Teacher: tidak ada upaya menulis audit sama sekali');
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function import_super_admin_audit_ditulis_sesudah_commit_batch_bukan_di_dalam_transaksi(): void
    {
        $dasar = DB::transactionLevel(); // pembungkus RefreshDatabase; di produksi 0
        $upaya = [];
        $this->catatUpaya($upaya);

        $this->commit($this->sa, [
            ['Ani', '0081140001', 'perempuan'], ['Budi', '0081140002', 'laki-laki'], ['Citra', '0081140003', 'perempuan'],
        ])->assertStatus(200)->assertJsonPath('data.committed', true);

        $this->assertCount(3, $upaya, 'satu audit per siswa');
        foreach ($upaya as [$level, $jumlahSiswa]) {
            $this->assertSame($dasar, $level, 'audit tidak boleh ditulis di dalam transaksi batch');
            $this->assertSame(3, $jumlahSiswa, 'saat audit ditulis, seluruh batch sudah tersimpan');
        }
        $this->assertSame(3, AuditLog::where('action', 'student_create')->where('actor_user_id', $this->sa->id)->count());
    }

    /** @test */
    public function import_super_admin_ditolak_tidak_ada_upaya_audit_dan_tidak_ada_siswa(): void
    {
        $upaya = [];
        $this->catatUpaya($upaya);

        $res = $this->commit($this->sa, [
            ['Ani', '0081150001', 'perempuan'], ['', '0081150002', 'laki-laki'], ['Budi', '0081150003', 'laki-laki'],
        ])->assertStatus(200);

        $this->assertFalse($res->json('data.committed'));
        $this->assertSame(0, Student::where('school_id', $this->school->id)->count());
        $this->assertSame([], $upaya);
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function super_admin_post_students_audit_ditulis_setelah_siswa_tersimpan_dengan_aktor_dan_target_benar(): void
    {
        $dasar = DB::transactionLevel();
        $upaya = [];
        $this->catatUpaya($upaya);

        $this->create($this->sa, '0081160001')->assertStatus(201);

        $this->assertCount(1, $upaya);
        $this->assertSame([$dasar, 1], $upaya[0], 'audit setelah commit pembuatan siswa');

        $log = AuditLog::first();
        $this->assertSame('student_create', $log->action);
        $this->assertSame($this->sa->id, (int) $log->actor_user_id);
        $this->assertSame(Student::where('nisn', '0081160001')->value('user_id'), (int) $log->target_user_id);
    }
}
