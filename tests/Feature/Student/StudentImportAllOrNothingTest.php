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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

// FEAT-ADMIN-002b (HANDOFF 5.1; addendum Student Import AON bagian 4 dan 5; IMP-AON-01, K1).
// Preview menjalankan aturan commit READ-ONLY dan menghasilkan kesalahan yang SAMA dengan commit; commit all-or-nothing
// untuk Teacher DAN Super Admin; K1 sama pada POST /students, preview, commit.
//
// STATUS EKSEKUSI: lihat docs/team-log/FEAT-ADMIN-002.md. Rollback di PostgreSQL sungguhan (di luar RefreshDatabase),
// kegagalan tak terduga saat commit, dan dua commit bersamaan ada di StudentImportRealTransactionTest.
class StudentImportAllOrNothingTest extends TestCase
{
    use RefreshDatabase;

    protected School $schoolA;
    protected School $schoolB;
    protected Rombel $rombelA1;
    protected Rombel $rombelA2;
    protected Rombel $rombelB1;
    protected User $teacher;
    protected User $sa;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->schoolA, $yearA] = $this->sekolah('SD A');
        [$this->schoolB, $yearB] = $this->sekolah('SD B');
        $this->rombelA1 = $this->rombel($this->schoolA, $yearA, 'VII-A');
        $this->rombelA2 = $this->rombel($this->schoolA, $yearA, 'VII-B');
        $this->rombelB1 = $this->rombel($this->schoolB, $yearB, 'VIII-A');

        $this->teacher = $this->guru($this->schoolA, '199001012020121001', $this->rombelA1);
        $this->sa = User::create(['role' => 'super_admin', 'username' => 'sa-aon', 'password' => 'secret']);
    }

    // ------------------------------------------------------------------ fixture

    protected function sekolah(string $name, bool $aktif = true): array
    {
        $school = School::create(['name' => $name]);
        $year = AcademicYear::create([
            'school_id' => $school->id, 'name' => '2026/2027', 'start_date' => '2026-07-01',
            'end_date' => '2027-06-30', 'is_active' => $aktif,
        ]);

        return [$school, $year];
    }

    protected function rombel(School $school, AcademicYear $year, string $name): Rombel
    {
        return Rombel::create(['school_id' => $school->id, 'academic_year_id' => $year->id, 'name' => $name, 'grade_level' => 7]);
    }

    protected function guru(School $school, string $nip, Rombel $rombel): User
    {
        $user = User::create(['role' => 'teacher', 'username' => $nip, 'password' => 'secret']);
        $teacher = Teacher::create([
            'user_id' => $user->id, 'school_id' => $school->id, 'fullname' => 'Guru ' . $nip,
            'nip' => $nip, 'gender' => 'perempuan', 'status' => 'active',
        ]);
        TeacherClassAssignment::create([
            'teacher_id' => $teacher->id, 'school_id' => $school->id,
            'academic_year_id' => $rombel->academic_year_id, 'rombel_id' => $rombel->id, 'is_active' => true,
        ]);

        return $user;
    }

    /** Siswa yang sudah ada (identitas permanen) dengan assignment aktif di $rombel (atau tanpa assignment bila null). */
    protected function siswaAda(School $school, string $nisn, ?Rombel $rombel): Student
    {
        $user = User::create(['role' => 'student', 'username' => $nisn, 'password' => 'secret']);
        $student = Student::create([
            'user_id' => $user->id, 'school_id' => $school->id, 'fullname' => 'Siswa ' . $nisn,
            'nisn' => $nisn, 'gender' => 'laki-laki', 'poin' => 0, 'status' => 'active',
        ]);

        if ($rombel) {
            StudentClassAssignment::create([
                'student_id' => $student->id, 'school_id' => $rombel->school_id, 'rombel_id' => $rombel->id,
                'academic_year_id' => $rombel->academic_year_id, 'status' => 'active',
            ]);
        }

        return $student;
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
        $path = 'test-imports/' . uniqid('aon_', true) . '.xlsx';
        Excel::store($export, $path, 'local');

        return new UploadedFile(storage_path('app/' . $path), 'siswa.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    protected function preview(User $u, int $rombelId, array $rows)
    {
        return $this->withHeaders($this->h($u))->post('/api/v1/student-imports/preview', ['file' => $this->xlsx($rows), 'rombel_id' => $rombelId]);
    }

    protected function commit(User $u, int $rombelId, array $rows)
    {
        return $this->withHeaders($this->h($u))->post('/api/v1/student-imports/commit', ['file' => $this->xlsx($rows), 'rombel_id' => $rombelId]);
    }

    /** @return array<string,int> jumlah baris tabel yang tidak boleh berubah bila import ditolak */
    protected function jejak(): array
    {
        return [
            'users'       => User::count(),
            'students'    => Student::count(),
            'qr_tokens'   => QrToken::count(),
            'assignments' => StudentClassAssignment::count(),
            'audit_logs'  => AuditLog::count(),
        ];
    }

    /** Pelaku: [nama, user, rombel_id]. Teacher memakai rombel aktifnya, Super Admin rombel yang sama (global). */
    protected function pelaku(): array
    {
        return ['teacher' => [$this->teacher, 'teacher'], 'super_admin' => [$this->sa, 'super_admin']];
    }

    /** Satu file berisi dua baris valid dan satu baris untuk tiap jenis kesalahan (nomor baris = indeks + 2). */
    protected function berkasSemuaJenis(): array
    {
        // Data awal: siswa yang memicu tiap aturan bisnis.
        $this->siswaAda($this->schoolA, '0000000011', $this->rombelA1);   // duplicate_assignment
        $this->siswaAda($this->schoolA, '0000000012', $this->rombelA2);   // assignment_conflict (rombel lain, tahun sama)
        $this->siswaAda($this->schoolB, '0000000013', $this->rombelB1);   // cross_school_nisn
        // NISN sama dengan username staf (NIP guru) = nisn_conflicts_with_staff_username

        return [
            ['Valid Satu', '0000000001', 'laki-laki'],        // 2
            ['', '0000000002', 'perempuan'],                  // 3 struktural: nama kosong
            ['Dup', '0000000011', 'laki-laki'],               // 4 duplicate_assignment
            ['Konflik', '0000000012', 'laki-laki'],           // 5 assignment_conflict
            ['Lintas', '0000000013', 'laki-laki'],            // 6 cross_school_nisn
            ['Staf', '199001012020121001', 'perempuan'],      // 7 nisn_conflicts_with_staff_username
            ['Kembar A', '0000000020', 'laki-laki'],          // 8 valid (pertama)
            ['Kembar B', '0000000020', 'laki-laki'],          // 9 NISN kembar dalam file
            ['Gender', '0000000003', 'banci'],                // 10 struktural: gender salah
            ['Valid Dua', '0000000004', 'perempuan'],         // 11
        ];
    }

    // ------------------------------------------------------------------ all-or-nothing per jenis kesalahan

    /** @test */
    public function satu_jenis_kesalahan_menolak_seluruh_file_nol_baris_tersimpan_teacher_dan_super_admin(): void
    {
        $this->siswaAda($this->schoolA, '0000000011', $this->rombelA1);
        $this->siswaAda($this->schoolA, '0000000012', $this->rombelA2);
        $this->siswaAda($this->schoolB, '0000000013', $this->rombelB1);

        $kasus = [
            'struktural'              => [['', '0000000002', 'perempuan'], 3, 'validation_failed'],
            'duplicate_assignment'    => [['Dup', '0000000011', 'laki-laki'], 3, 'duplicate_assignment'],
            'assignment_conflict'     => [['Konflik', '0000000012', 'laki-laki'], 3, 'assignment_conflict'],
            'cross_school_nisn'       => [['Lintas', '0000000013', 'laki-laki'], 3, 'cross_school_nisn'],
            'nisn_staf'               => [['Staf', '199001012020121001', 'perempuan'], 3, 'nisn_conflicts_with_staff_username'],
            'nisn_kembar_dalam_file'  => [['Kembar', '0000000001', 'laki-laki'], 3, 'duplicate_assignment'],
        ];

        foreach ($this->pelaku() as $nama => [$user]) {
            foreach ($kasus as $jenis => [$barisBermasalah, $nomor, $kode]) {
                $rows = [['Valid', '0000000001', 'laki-laki'], $barisBermasalah, ['Valid Dua', '0000000004', 'perempuan']];
                $sebelum = $this->jejak();

                $res = $this->commit($user, $this->rombelA1->id, $rows)->assertStatus(200);

                $this->assertFalse($res->json('data.committed'), "$nama/$jenis");
                $this->assertSame(0, $res->json('data.successful_rows'), "$nama/$jenis");
                $this->assertSame($kode, $res->json('data.errors.0.code'), "$nama/$jenis");
                $this->assertSame($nomor, $res->json('data.errors.0.row'), "$nama/$jenis");
                $this->assertSame($sebelum, $this->jejak(), "$nama/$jenis: tidak ada baris yang boleh tersimpan");
                $this->assertSame(0, Student::whereIn('nisn', ['0000000004'])->count(), "$nama/$jenis: baris valid ikut ditolak");
            }
        }
    }

    /** @test */
    public function semua_kesalahan_dilaporkan_sekaligus_berurut_dengan_row_field_code_message(): void
    {
        foreach ($this->pelaku() as $nama => [$user]) {
            $rows = $this->berkasSemuaJenis();
            $sebelum = $this->jejak();

            $res = $this->commit($user, $this->rombelA1->id, $rows)->assertStatus(200);
            $errors = $res->json('data.errors');

            $this->assertFalse($res->json('data.committed'));
            $this->assertSame([3, 4, 5, 6, 7, 9, 10], array_column($errors, 'row'), $nama);
            $this->assertSame(
                ['validation_failed', 'duplicate_assignment', 'assignment_conflict', 'cross_school_nisn', 'nisn_conflicts_with_staff_username', 'duplicate_assignment', 'validation_failed'],
                array_column($errors, 'code'),
                $nama
            );
            $this->assertSame(['name', null, null, null, 'nisn', null, 'gender'], array_column($errors, 'field'), $nama);
            foreach ($errors as $e) {
                $this->assertNotSame('', $e['message']);
            }
            $this->assertSame(7, $res->json('data.rejected_rows'));
            $this->assertSame(10, $res->json('data.total_rows'));
            $this->assertSame($sebelum, $this->jejak(), $nama);

            // Bersihkan data awal untuk putaran pelaku berikutnya.
            StudentClassAssignment::query()->delete();
            Student::query()->delete();
            User::where('role', 'student')->delete();
            ImportBatch::query()->delete();
        }
    }

    // ------------------------------------------------------------------ paritas preview vs commit

    /** @test */
    public function preview_menghasilkan_kesalahan_yang_sama_persis_dengan_commit_teacher_dan_super_admin(): void
    {
        foreach ($this->pelaku() as $nama => [$user]) {
            $rows = $this->berkasSemuaJenis();
            $sebelum = $this->jejak();

            $preview = $this->preview($user, $this->rombelA1->id, $rows)->assertStatus(200);
            $this->assertSame($sebelum, $this->jejak(), "$nama: preview tidak boleh menyimpan apa pun");

            $commit = $this->commit($user, $this->rombelA1->id, $rows)->assertStatus(200);

            $this->assertSame($commit->json('data.errors'), $preview->json('data.errors'), "$nama: paritas errors[]");
            $this->assertFalse($preview->json('data.can_commit'));
            $this->assertFalse($commit->json('data.committed'));

            StudentClassAssignment::query()->delete();
            Student::query()->delete();
            User::where('role', 'student')->delete();
            ImportBatch::query()->delete();
        }
    }

    /** @test */
    public function nisn_kembar_dalam_file_menghasilkan_duplicate_assignment_di_baris_kedua_baik_preview_maupun_commit(): void
    {
        $rows = [['Ani', '0000000001', 'perempuan'], ['Ani Lagi', '0000000001', 'perempuan']];

        $p = $this->preview($this->sa, $this->rombelA1->id, $rows)->assertStatus(200);
        $c = $this->commit($this->sa, $this->rombelA1->id, $rows)->assertStatus(200);

        foreach ([$p, $c] as $res) {
            $this->assertCount(1, $res->json('data.errors'));
            $this->assertSame(3, $res->json('data.errors.0.row'));
            $this->assertSame('duplicate_assignment', $res->json('data.errors.0.code'));
        }
        $this->assertSame(0, Student::count());
    }

    /** @test */
    public function nisn_kembar_yang_baris_pertamanya_gagal_dinilai_ulang_dari_keadaan_awal_bukan_duplikat(): void
    {
        // Baris pertama gagal (assignment_conflict), jadi tidak ada yang "terdaftar"; baris kedua gagal dengan kode yang sama.
        $this->siswaAda($this->schoolA, '0000000012', $this->rombelA2);
        $rows = [['Konflik 1', '0000000012', 'laki-laki'], ['Konflik 2', '0000000012', 'laki-laki']];

        $p = $this->preview($this->sa, $this->rombelA1->id, $rows)->assertStatus(200);
        $c = $this->commit($this->sa, $this->rombelA1->id, $rows)->assertStatus(200);

        $this->assertSame(['assignment_conflict', 'assignment_conflict'], array_column($p->json('data.errors'), 'code'));
        $this->assertSame($c->json('data.errors'), $p->json('data.errors'));
    }

    /** @test */
    public function file_valid_preview_can_commit_true_dan_commit_menyimpan_semuanya(): void
    {
        foreach ($this->pelaku() as $nama => [$user]) {
            $rows = [['Ani', '0000000001', 'perempuan'], ['Budi', '0000000002', 'laki-laki'], ['Citra', '0000000003', 'perempuan']];

            $p = $this->preview($user, $this->rombelA1->id, $rows)->assertStatus(200);
            $this->assertTrue($p->json('data.can_commit'), $nama);
            $this->assertSame([], $p->json('data.errors'));
            // Field lama tetap (aditif).
            foreach (['total_rows', 'valid_count', 'invalid_count', 'invalid_rows', 'sample_valid'] as $k) {
                $this->assertArrayHasKey($k, $p->json('data'), "$nama: $k");
            }
            $this->assertSame(3, $p->json('data.valid_count'));

            $c = $this->commit($user, $this->rombelA1->id, $rows)->assertStatus(200);
            $this->assertTrue($c->json('data.committed'), $nama);
            $this->assertSame(3, $c->json('data.successful_rows'));
            $this->assertSame(3, Student::count());
            $this->assertSame(3, StudentClassAssignment::where('rombel_id', $this->rombelA1->id)->count());

            AuditLog::query()->delete();
            QrToken::query()->delete();
            StudentClassAssignment::query()->delete();
            Student::query()->delete();
            User::where('role', 'student')->delete();
            ImportBatch::query()->delete();
        }
    }

    /** @test */
    public function preview_lolos_lalu_data_berubah_commit_menolak_seluruhnya(): void
    {
        $rows = [['Ani', '0000000001', 'perempuan'], ['Budi', '0000000002', 'laki-laki']];

        $this->preview($this->sa, $this->rombelA1->id, $rows)->assertStatus(200)->assertJsonPath('data.can_commit', true);

        // Setelah preview, siswa ber-NISN yang sama didaftarkan di sekolah lain.
        $this->siswaAda($this->schoolB, '0000000002', $this->rombelB1);
        $sebelum = $this->jejak();

        $c = $this->commit($this->sa, $this->rombelA1->id, $rows)->assertStatus(200);

        $this->assertFalse($c->json('data.committed'));
        $this->assertSame('cross_school_nisn', $c->json('data.errors.0.code'));
        $this->assertSame(0, Student::where('nisn', '0000000001')->count(), 'baris valid pertama ikut ditolak');
        $this->assertSame($sebelum, $this->jejak());
    }

    // ------------------------------------------------------------------ preview read-only dan jumlah query

    /** @test */
    public function preview_tidak_menjalankan_perintah_tulis_ke_database(): void
    {
        $this->siswaAda($this->schoolA, '0000000011', $this->rombelA1);
        $rows = [['Ani', '0000000001', 'perempuan'], ['Dup', '0000000011', 'laki-laki'], ['', '0000000005', 'laki-laki']];

        $this->preview($this->sa, $this->rombelA1->id, $rows); // pemanasan (token, cache)
        auth()->forgetGuards();
        $headers = $this->h($this->sa);
        $file = $this->xlsx($rows);

        $writes = [];
        DB::listen(function ($q) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|truncate)\b/i', $q->sql)) {
                $writes[] = $q->sql;
            }
        });

        $this->withHeaders($headers)->post('/api/v1/student-imports/preview', ['file' => $file, 'rombel_id' => $this->rombelA1->id])->assertStatus(200);

        $this->assertSame([], $writes, 'preview read-only: tanpa INSERT/UPDATE/DELETE');
    }

    /** @test */
    public function jumlah_query_preview_tidak_tumbuh_per_baris(): void
    {
        $hitung = function (int $n): int {
            $rows = [];
            for ($i = 1; $i <= $n; $i++) {
                $rows[] = ['Siswa ' . $i, sprintf('77%08d', $i), 'laki-laki'];
            }
            // Campuran: sebagian NISN sudah ada (rombel lain), sebagian baru.
            for ($i = 1; $i <= intdiv($n, 2); $i++) {
                $this->siswaAda($this->schoolA, sprintf('88%08d', $i), $this->rombelA2);
                $rows[] = ['Ada ' . $i, sprintf('88%08d', $i), 'laki-laki'];
            }
            $file = $this->xlsx($rows);
            auth()->forgetGuards();
            $headers = $this->h($this->sa);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->withHeaders($headers)->post('/api/v1/student-imports/preview', ['file' => $file, 'rombel_id' => $this->rombelA1->id])->assertStatus(200);
            $total = count(DB::getQueryLog());
            DB::disableQueryLog();
            StudentClassAssignment::query()->delete();
            Student::query()->delete();
            User::where('role', 'student')->delete();

            return $total;
        };

        $hitung(2); // pemanasan
        $kecil = $hitung(4);
        $besar = $hitung(60);

        $this->assertSame($kecil, $besar, 'jumlah query preview harus tetap (kecil=' . $kecil . ', besar=' . $besar . ')');
    }

    // ------------------------------------------------------------------ K1: POST /students, preview, commit

    protected function tigaJalur(User $user, int $rombelId): array
    {
        $post = $this->withHeaders($this->h($user))->postJson('/api/v1/students', [
            'rombel_id' => $rombelId, 'name' => 'Uji K1', 'nisn' => '0000000099', 'gender' => 'laki-laki',
        ]);

        return [
            'POST /students' => $post->getStatusCode(),
            'preview'        => $this->preview($user, $rombelId, [['Uji K1', '0000000099', 'laki-laki']])->getStatusCode(),
            'commit'         => $this->commit($user, $rombelId, [['Uji K1', '0000000099', 'laki-laki']])->getStatusCode(),
        ];
    }

    /** @test */
    public function k1_teacher_rombel_bukan_miliknya_403_pada_ketiga_jalur(): void
    {
        $this->assertSame(['POST /students' => 403, 'preview' => 403, 'commit' => 403], $this->tigaJalur($this->teacher, $this->rombelA2->id));
        $this->assertSame(['POST /students' => 403, 'preview' => 403, 'commit' => 403], $this->tigaJalur($this->teacher, $this->rombelB1->id));
        $this->assertSame(0, Student::count());
    }

    /** @test */
    public function k1_teacher_rombel_tahun_ajaran_tidak_aktif_403_pada_ketiga_jalur(): void
    {
        [$sekolahC, $tahunC] = $this->sekolah('SD C', aktif: false);
        $rombelC = $this->rombel($sekolahC, $tahunC, 'IX-A');
        $guruC = $this->guru($sekolahC, '199002022020122002', $rombelC);

        $this->assertSame(['POST /students' => 403, 'preview' => 403, 'commit' => 403], $this->tigaJalur($guruC, $rombelC->id));
        $this->assertSame(0, Student::count());
    }

    /** @test */
    public function k1_super_admin_rombel_tidak_ada_atau_tahun_tidak_aktif_422_pada_ketiga_jalur(): void
    {
        [$sekolahC, $tahunC] = $this->sekolah('SD C', aktif: false);
        $rombelC = $this->rombel($sekolahC, $tahunC, 'IX-A');

        $this->assertSame(['POST /students' => 422, 'preview' => 422, 'commit' => 422], $this->tigaJalur($this->sa, 999999));
        $this->assertSame(['POST /students' => 422, 'preview' => 422, 'commit' => 422], $this->tigaJalur($this->sa, $rombelC->id));
        $this->assertSame(0, Student::count());

        $res = $this->preview($this->sa, $rombelC->id, [['Uji', '0000000099', 'laki-laki']]);
        $this->assertSame('validation_failed', $res->json('error.code'));
    }

    /** @test */
    public function k1_headmaster_dan_student_403_pada_ketiga_jalur(): void
    {
        $hm = User::create(['role' => 'headmaster', 'username' => 'hm-aon', 'password' => 'secret']);
        $this->siswaAda($this->schoolA, '0000000050', $this->rombelA1);
        $studentUser = User::where('username', '0000000050')->first();

        foreach ([$hm, $studentUser] as $user) {
            $this->assertSame(['POST /students' => 403, 'preview' => 403, 'commit' => 403], $this->tigaJalur($user, $this->rombelA1->id));
        }
    }

    /** @test */
    public function preview_menolak_file_lebih_dari_100_baris_seperti_commit(): void
    {
        $rows = [];
        for ($i = 1; $i <= 101; $i++) {
            $rows[] = ['Siswa ' . $i, sprintf('66%08d', $i), 'laki-laki'];
        }

        // Tepat 100 baris masih diterima preview (commit 100 baris diuji di ImportSynchronousTest).
        $res = $this->preview($this->sa, $this->rombelA1->id, array_slice($rows, 0, 100));
        $res->assertStatus(200);
        $this->assertTrue($res->json('data.can_commit'));

        $this->preview($this->sa, $this->rombelA1->id, $rows)->assertStatus(422);
        $this->assertSame('validation_failed', $this->preview($this->sa, $this->rombelA1->id, $rows)->json('error.code'));
        $this->commit($this->sa, $this->rombelA1->id, $rows)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->assertSame(0, Student::count());
    }

    /** @test */
    public function preview_tanpa_rombel_id_422_dan_tanpa_menyimpan_apa_pun(): void
    {
        $this->withHeaders($this->h($this->sa))->post('/api/v1/student-imports/preview', ['file' => $this->xlsx([['Ani', '0000000001', 'perempuan']])])
            ->assertStatus(422);
        $this->assertSame(0, Student::count());
    }
}
