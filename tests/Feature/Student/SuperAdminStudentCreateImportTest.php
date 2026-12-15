<?php

namespace Tests\Feature\Student;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\ImportBatch;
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

// FEAT-ADMIN-002 (SoT-Amendment-FEAT-ADMIN-DS01-DS08: DS-02; Matrix v5.4 DRAF). Super Admin create/import Student
// (global; sekolah, rombel, tahun ajaran diturunkan dari Rombel yang harus berada pada Academic Year aktif) dan
// import ALL-OR-NOTHING untuk Teacher dan Super Admin. Keputusan pemilik: audit `student_create` hanya untuk aksi
// Super Admin; status import terbaca oleh pemilik batch (termasuk Super Admin); Teacher/Headmaster/Student tidak berubah
// kecuali all-or-nothing pada import.
//
// STATUS EKSEKUSI: lihat docs/team-log/FEAT-ADMIN-002.md.
class SuperAdminStudentCreateImportTest extends TestCase
{
    use RefreshDatabase;

    protected School $schoolA;
    protected School $schoolB;
    protected Rombel $rombelA;
    protected Rombel $rombelB;
    protected User $teacherUser;
    protected User $sa;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->schoolA, $this->rombelA] = $this->sekolah('SD A', 'VII-A');
        [$this->schoolB, $this->rombelB] = $this->sekolah('SD B', 'VIII-A');

        $this->teacherUser = User::create(['role' => 'teacher', 'username' => '199001012020121001', 'password' => 'secret']);
        $teacher = Teacher::create([
            'user_id' => $this->teacherUser->id, 'school_id' => $this->schoolA->id, 'fullname' => 'Bu Guru',
            'nip' => '199001012020121001', 'gender' => 'perempuan', 'status' => 'active',
        ]);
        TeacherClassAssignment::create([
            'teacher_id' => $teacher->id, 'school_id' => $this->schoolA->id,
            'academic_year_id' => $this->rombelA->academic_year_id, 'rombel_id' => $this->rombelA->id, 'is_active' => true,
        ]);

        $this->sa = User::create(['role' => 'super_admin', 'username' => 'sa-adm2', 'password' => 'secret']);
    }

    private function sekolah(string $name, string $rombelName, bool $tahunAktif = true): array
    {
        $school = School::create(['name' => $name]);
        $year = AcademicYear::create([
            'school_id' => $school->id, 'name' => '2026/2027', 'start_date' => '2026-07-01',
            'end_date' => '2027-06-30', 'is_active' => $tahunAktif,
        ]);
        $rombel = Rombel::create([
            'school_id' => $school->id, 'academic_year_id' => $year->id, 'name' => $rombelName, 'grade_level' => 7,
        ]);

        return [$school, $rombel];
    }

    protected function h(User $user): array
    {
        $token = auth('api')->login($user);

        return ['Accept' => 'application/json', 'Authorization' => "Bearer {$token}"];
    }

    protected function xlsx(array $rows): UploadedFile
    {
        $export = new class($rows) implements FromArray, WithHeadings {
            public function __construct(private array $rows) {}
            public function array(): array { return $this->rows; }
            public function headings(): array { return ['Nama Lengkap', 'NISN', 'Gender']; }
        };
        $path = 'test-imports/' . uniqid('adm2_', true) . '.xlsx';
        Excel::store($export, $path, 'local');

        return new UploadedFile(storage_path('app/' . $path), 'siswa.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    protected function create(User $user, int $rombelId, string $nisn = '0051110001', string $name = 'Ani')
    {
        return $this->withHeaders($this->h($user))->postJson('/api/v1/students', [
            'rombel_id' => $rombelId, 'name' => $name, 'nisn' => $nisn, 'gender' => 'perempuan',
        ]);
    }

    protected function commit(User $user, int $rombelId, array $rows)
    {
        return $this->withHeaders($this->h($user))->post('/api/v1/student-imports/commit', [
            'file' => $this->xlsx($rows), 'rombel_id' => $rombelId,
        ]);
    }

    // ---------- POST /students oleh Super Admin ----------

    /** @test */
    public function super_admin_create_di_rombel_sekolah_mana_pun_scope_diturunkan_dari_rombel(): void
    {
        $this->create($this->sa, $this->rombelA->id, '0051110001')->assertStatus(201);
        $this->create($this->sa, $this->rombelB->id, '0051110002')->assertStatus(201);

        $a = Student::where('nisn', '0051110001')->first();
        $b = Student::where('nisn', '0051110002')->first();
        $this->assertSame($this->schoolA->id, $a->school_id);
        $this->assertSame($this->schoolB->id, $b->school_id);

        $asg = StudentClassAssignment::where('student_id', $b->id)->first();
        $this->assertSame($this->rombelB->id, $asg->rombel_id);
        $this->assertSame($this->rombelB->academic_year_id, $asg->academic_year_id);
        $this->assertSame('active', $asg->status);
        $this->assertSame('0051110002', $b->user->username);
    }

    /** @test */
    public function audit_student_create_hanya_untuk_aksi_super_admin_aktor_dan_target_benar(): void
    {
        $this->create($this->teacherUser, $this->rombelA->id, '0051110001')->assertStatus(201);
        $this->assertSame(0, AuditLog::count(), 'aksi Teacher tidak diaudit (perilaku lama)');

        $this->create($this->sa, $this->rombelA->id, '0051110002')->assertStatus(201);

        $log = AuditLog::first();
        $this->assertSame(1, AuditLog::count());
        $this->assertSame('student_create', $log->action);
        $this->assertSame($this->sa->id, (int) $log->actor_user_id);
        $this->assertSame(Student::where('nisn', '0051110002')->first()->user_id, (int) $log->target_user_id);
    }

    /** @test */
    public function super_admin_rombel_tahun_ajaran_tidak_aktif_ditolak_422_tanpa_efek_dan_tanpa_audit(): void
    {
        [, $nonaktif] = $this->sekolah('SD C', 'IX-A', tahunAktif: false);

        $this->create($this->sa, $nonaktif->id)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');

        $this->assertSame(0, Student::count());
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function super_admin_rombel_tidak_ada_422_validasi_seperti_teacher(): void
    {
        $this->create($this->sa, 999999)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->assertSame(0, Student::count());
    }

    /** @test */
    public function super_admin_nisn_sekolah_lain_403_cross_school_dan_nisn_bentrok_staf_422(): void
    {
        $this->create($this->sa, $this->rombelA->id, '0051110001')->assertStatus(201);

        $this->create($this->sa, $this->rombelB->id, '0051110001')->assertStatus(403)
            ->assertJsonPath('error.code', 'cross_school_nisn');

        $this->create($this->sa, $this->rombelB->id, '199001012020121001')->assertStatus(422)
            ->assertJsonPath('error.code', 'nisn_conflicts_with_staff_username');

        $this->assertSame(1, Student::count());
    }

    /** @test */
    public function headmaster_dan_student_403_pada_create_dan_semua_endpoint_import(): void
    {
        $hm = User::create(['role' => 'headmaster', 'username' => 'hm-adm2', 'password' => 'secret']);
        $student = $this->create($this->sa, $this->rombelA->id, '0051110001')->assertStatus(201);
        $studentUser = Student::first()->user;

        foreach ([$hm, $studentUser] as $user) {
            $this->create($user, $this->rombelA->id, '0051110009')->assertStatus(403);
            $this->withHeaders($this->h($user))->get('/api/v1/student-imports/template')->assertStatus(403);
            $this->commit($user, $this->rombelA->id, [['X', '0051110008', 'laki-laki']])->assertStatus(403);
        }

        $this->assertSame(1, Student::count());
    }

    /** @test */
    public function teacher_tidak_berubah_rombel_lain_403_dan_super_admin_tetap_dilarang_di_aksi_lain(): void
    {
        $this->create($this->teacherUser, $this->rombelB->id, '0051110003')->assertStatus(403);
        $this->assertSame(0, Student::count());

        $this->create($this->sa, $this->rombelA->id, '0051110001')->assertStatus(201);
        $id = Student::first()->id;

        // DS-02: hanya create/import; aksi lain pada Student tetap Teacher.
        $this->withHeaders($this->h($this->sa))->patchJson("/api/v1/students/{$id}", ['name' => 'Baru'])->assertStatus(403);
        $this->withHeaders($this->h($this->sa))->postJson("/api/v1/students/{$id}/reset-password", ['new_password' => 'passwordbaru1'])->assertStatus(403);
        $this->withHeaders($this->h($this->sa))->postJson("/api/v1/students/{$id}/inactive")->assertStatus(403);
        $this->withHeaders($this->h($this->sa))->postJson("/api/v1/students/{$id}/graduate")->assertStatus(403);
        $this->assertSame('active', Student::find($id)->status);
    }

    // ---------- import ----------

    /** @test */
    public function super_admin_import_semua_valid_committed_audit_per_siswa_dan_status_terbaca_pemilik(): void
    {
        $this->withHeaders($this->h($this->sa))->get('/api/v1/student-imports/template')->assertStatus(200);
        $this->withHeaders($this->h($this->sa))->post('/api/v1/student-imports/preview', ['file' => $this->xlsx([['Ani', '0051110001', 'perempuan']]), 'rombel_id' => $this->rombelB->id])
            ->assertStatus(200);

        $res = $this->commit($this->sa, $this->rombelB->id, [
            ['Ani', '0051110001', 'perempuan'], ['Budi', '0051110002', 'laki-laki'], ['Citra', '0051110003', 'perempuan'],
        ])->assertStatus(200);

        $this->assertTrue($res->json('data.committed'));
        $this->assertSame(3, $res->json('data.successful_rows'));
        $this->assertSame(0, $res->json('data.rejected_rows'));
        $this->assertSame([], $res->json('data.errors'));
        $this->assertSame(3, Student::where('school_id', $this->schoolB->id)->count());
        $this->assertSame(3, StudentClassAssignment::where('rombel_id', $this->rombelB->id)->count());

        $logs = AuditLog::all();
        $this->assertCount(3, $logs);
        foreach ($logs as $log) {
            $this->assertSame('student_create', $log->action);
            $this->assertSame($this->sa->id, (int) $log->actor_user_id);
        }

        $batchId = $res->json('data.batch_id');
        $status = $this->withHeaders($this->h($this->sa))->get("/api/v1/student-imports/status/{$batchId}")->assertStatus(200);
        $this->assertSame('done', $status->json('data.status'));
        $this->assertSame(3, $status->json('data.successful_rows'));

        // Bukan pemilik batch -> 404; Headmaster -> 403 (batas role tidak berubah).
        $this->withHeaders($this->h($this->teacherUser))->get("/api/v1/student-imports/status/{$batchId}")->assertStatus(404);
        $hm = User::create(['role' => 'headmaster', 'username' => 'hm-adm2', 'password' => 'secret']);
        $this->withHeaders($this->h($hm))->get("/api/v1/student-imports/status/{$batchId}")->assertStatus(403);
    }

    /** @test */
    public function super_admin_import_ada_satu_baris_salah_tidak_ada_siswa_tersimpan_semua_kesalahan_dilaporkan(): void
    {
        $this->create($this->sa, $this->rombelB->id, '0051110005', 'Sudah Ada')->assertStatus(201);
        AuditLog::query()->delete();

        $res = $this->commit($this->sa, $this->rombelB->id, [
            ['Ani', '0051110001', 'perempuan'],        // baris 2: valid
            ['', '0051110002', 'laki-laki'],           // baris 3: nama kosong (struktural)
            ['Sudah Ada', '0051110005', 'perempuan'],  // baris 4: duplicate_assignment (bisnis)
            ['Dedi', '0051110004', 'banci'],           // baris 5: gender salah (struktural)
            ['Budi', '0051110006', 'laki-laki'],       // baris 6: valid
        ])->assertStatus(200);

        $this->assertFalse($res->json('data.committed'));
        $this->assertSame(5, $res->json('data.total_rows'));
        $this->assertSame(0, $res->json('data.successful_rows'));
        $this->assertSame(3, $res->json('data.rejected_rows'));

        $errors = collect($res->json('data.errors'));
        $this->assertSame([3, 4, 5], $errors->pluck('row')->all());
        $this->assertSame(['name', null, 'gender'], $errors->pluck('field')->all());
        $this->assertSame(['validation_failed', 'duplicate_assignment', 'validation_failed'], $errors->pluck('code')->all());
        foreach ($errors as $e) {
            $this->assertNotSame('', $e['message']);
        }

        // Tidak ada yang tersimpan: hanya siswa yang sudah ada sebelum import.
        $this->assertSame(1, Student::count());
        $this->assertSame(0, Student::whereIn('nisn', ['0051110001', '0051110006'])->count());
        $this->assertSame(0, User::whereIn('username', ['0051110001', '0051110006'])->count());
        $this->assertSame(1, StudentClassAssignment::count());
        $this->assertSame(0, AuditLog::count());

        // Hasil terbaca lewat status oleh pemilik.
        $status = $this->withHeaders($this->h($this->sa))
            ->get('/api/v1/student-imports/status/' . $res->json('data.batch_id'))->assertStatus(200);
        $this->assertSame('rejected', $status->json('data.status'));
        $this->assertCount(3, $status->json('data.errors'));
    }

    /** @test */
    public function teacher_import_juga_all_or_nothing_dan_tanpa_audit(): void
    {
        $res = $this->commit($this->teacherUser, $this->rombelA->id, [
            ['Ani', '0051110001', 'perempuan'],
            ['Budi', '0051110002', 'tidak-jelas'],
            ['Citra', '0051110003', 'perempuan'],
        ])->assertStatus(200);

        $this->assertFalse($res->json('data.committed'));
        $this->assertSame(0, $res->json('data.successful_rows'));
        $this->assertSame(1, $res->json('data.rejected_rows'));
        $this->assertSame(3, $res->json('data.errors.0.row'));
        $this->assertSame(0, Student::count());
        $this->assertSame(0, AuditLog::count());
    }

    /** @test */
    public function teacher_import_semua_valid_tetap_berhasil_tanpa_audit_dan_rombel_lain_403(): void
    {
        $res = $this->commit($this->teacherUser, $this->rombelA->id, [
            ['Ani', '0051110001', 'perempuan'], ['Budi', '0051110002', 'laki-laki'],
        ])->assertStatus(200);

        $this->assertTrue($res->json('data.committed'));
        $this->assertSame(2, $res->json('data.successful_rows'));
        $this->assertSame(0, AuditLog::count());

        $this->commit($this->teacherUser, $this->rombelB->id, [['X', '0051110009', 'laki-laki']])->assertStatus(403);
        $this->assertSame(2, Student::count());
    }

    /** @test */
    public function nisn_kembar_di_dalam_file_menolak_seluruh_import(): void
    {
        $res = $this->commit($this->sa, $this->rombelA->id, [
            ['Ani', '0051110001', 'perempuan'],
            ['Ani Lagi', '0051110001', 'perempuan'],
            ['Budi', '0051110002', 'laki-laki'],
        ])->assertStatus(200);

        $this->assertFalse($res->json('data.committed'));
        $this->assertSame(3, $res->json('data.errors.0.row'));
        $this->assertSame('duplicate_assignment', $res->json('data.errors.0.code'));
        $this->assertSame(0, Student::count());
    }

    /** @test */
    public function super_admin_import_rombel_tahun_tidak_aktif_ditolak_seluruh_request_dan_rombel_tidak_ada_422(): void
    {
        [, $nonaktif] = $this->sekolah('SD C', 'IX-A', tahunAktif: false);

        $this->commit($this->sa, $nonaktif->id, [['Ani', '0051110001', 'perempuan']])->assertStatus(422);
        $this->commit($this->sa, 999999, [['Ani', '0051110001', 'perempuan']])->assertStatus(422);

        $this->assertSame(0, Student::count());
        $this->assertSame(0, AuditLog::count());
    }
}
