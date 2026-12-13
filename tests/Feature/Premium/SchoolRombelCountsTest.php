<?php

namespace Tests\Feature\Premium;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\QrToken;
use App\Models\Rombel;
use App\Models\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSchoolFixtures;
use Tests\TestCase;

// FEAT-ADMIN-003 (SoT-Amendment-FEAT-ADMIN-DS01-DS08 DS-06, bagian 2.3): item GET /schools/{school_id}/rombels bertambah
// wali_kelas, student_count, qr_pending_count. Keputusan pemilik: student_count = semua siswa dengan assignment active
// (apa pun status siswanya); qr_pending_count = bagian darinya yang students.status = active dan belum pernah punya QR.
//
// STATUS EKSEKUSI: lihat docs/team-log/FEAT-ADMIN-003.md.
class SchoolRombelCountsTest extends TestCase
{
    use RefreshDatabase, CreatesSchoolFixtures;

    private ?\App\Models\User $saUser = null;

    private function sa(): string
    {
        $this->saUser ??= $this->fxSuperAdmin('sa_adm3');

        return $this->fxToken($this->saUser);
    }

    private function list(School $school, string $query = '')
    {
        auth()->forgetGuards();
        $token = $this->sa();
        auth()->forgetGuards();

        return $this->getJson("/api/v1/schools/{$school->id}/rombels{$query}", ['Authorization' => "Bearer {$token}"]);
    }

    /** siswa dengan assignment active di $rombel; $qr: 'pending' | 'issued' | 'none' (tanpa baris qr_tokens). */
    private function siswa(School $school, Rombel $rombel, string $nisn, string $qr = 'pending', string $status = 'active')
    {
        $student = $this->fxStudent($school, $nisn)->student;
        $student->update(['status' => $status]);
        $this->fxStudentAssignment($student, $rombel);

        if ($qr !== 'none') {
            QrToken::create([
                'student_id'     => $student->id,
                'token_hash'     => Hash::make((string) Str::uuid()),
                'regenerated_at' => $qr === 'issued' ? now() : null,
            ]);
        }

        return $student;
    }

    private function dunia(): array
    {
        $school = $this->fxSchool('SD Tiga');
        $year = $this->fxAcademicYear($school);
        $rombel = $this->fxRombel($school, $year, 'VII-A');

        return compact('school', 'year', 'rombel');
    }

    /** @test */
    public function rombel_kosong_tiga_field_baru_di_akhir_dan_lima_field_lama_tidak_berubah(): void
    {
        $w = $this->dunia();

        $item = $this->list($w['school'])->assertStatus(200)->json('data.0');

        $this->assertSame(['id', 'name', 'grade_level', 'academic_year_id', 'premium_until', 'wali_kelas', 'student_count', 'qr_pending_count'], array_keys($item));
        $this->assertSame([], $item['wali_kelas']);
        $this->assertSame(0, $item['student_count']);
        $this->assertSame(0, $item['qr_pending_count']);
        $this->assertNull($item['premium_until']);
    }

    /** @test */
    public function student_count_semua_assignment_aktif_dan_qr_pending_hanya_siswa_active_belum_punya_qr(): void
    {
        $w = $this->dunia();
        $r = $w['rombel'];

        $this->siswa($w['school'], $r, '0051110001', 'pending');                 // dihitung keduanya
        $this->siswa($w['school'], $r, '0051110002', 'pending');                 // dihitung keduanya
        $this->siswa($w['school'], $r, '0051110003', 'none');                    // tanpa baris qr_tokens: belum pernah
        $this->siswa($w['school'], $r, '0051110004', 'issued');                  // sudah punya QR: bukan pending
        $this->siswa($w['school'], $r, '0051110005', 'pending', 'inactive');     // assignment aktif, siswa inactive
        $this->siswa($w['school'], $r, '0051110006', 'pending', 'graduated');    // assignment aktif, siswa graduated

        // assignment berakhir: tidak dihitung sama sekali.
        $ended = $this->siswa($w['school'], $r, '0051110007', 'pending');
        $ended->studentClassAssignments()->update(['status' => 'ended']);

        $item = $this->list($w['school'])->assertStatus(200)->json('data.0');

        $this->assertSame(6, $item['student_count']);
        $this->assertSame(3, $item['qr_pending_count']);
        $this->assertLessThanOrEqual($item['student_count'], $item['qr_pending_count']);
    }

    /** @test */
    public function wali_kelas_hanya_guru_dengan_assignment_aktif(): void
    {
        $w = $this->dunia();
        $lain = $this->fxRombel($w['school'], $w['year'], 'VII-B');

        $aktif = $this->fxTeacher($w['school'], '1001')->teacher;
        $aktif->update(['fullname' => 'Bu Rina']);
        $this->fxTeacherAssignment($aktif, $w['rombel']);

        $nonaktif = $this->fxTeacher($w['school'], '1002')->teacher;
        $nonaktif->update(['fullname' => 'Pak Lama']);
        $this->fxTeacherAssignment($nonaktif, $lain)->update(['is_active' => false]);

        $data = collect($this->list($w['school'])->assertStatus(200)->json('data'))->keyBy('name');

        $this->assertSame([['id' => $aktif->id, 'name' => 'Bu Rina']], $data['VII-A']['wali_kelas']);
        $this->assertSame([], $data['VII-B']['wali_kelas']);
    }

    /** @test */
    public function jumlah_query_tetap_tidak_per_baris(): void
    {
        $w = $this->dunia();
        $this->siswa($w['school'], $w['rombel'], '0051110001');
        $t = $this->fxTeacher($w['school'], '1001')->teacher;
        $this->fxTeacherAssignment($t, $w['rombel']);

        $hitung = function () use ($w): int {
            $this->list($w['school'])->assertStatus(200); // pemanasan
            auth()->forgetGuards();
            $token = $this->sa();
            auth()->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson("/api/v1/schools/{$w['school']->id}/rombels", ['Authorization' => "Bearer {$token}"])->assertStatus(200);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $satu = $hitung();

        foreach (['VII-B', 'VII-C', 'VII-D', 'VII-E', 'VII-F'] as $i => $nama) {
            $r = $this->fxRombel($w['school'], $w['year'], $nama);
            $this->siswa($w['school'], $r, '00522' . $i . '0001');
            $this->siswa($w['school'], $r, '00522' . $i . '0002', 'issued');
            $g = $this->fxTeacher($w['school'], '20' . $i . '1')->teacher;
            $this->fxTeacherAssignment($g, $r);
        }

        $this->assertSame($satu, $hitung(), 'jumlah query tidak boleh naik dengan jumlah rombel');
        $this->assertCount(6, $this->list($w['school'])->json('data'));
    }

    /** @test */
    public function paginasi_hitungan_benar_per_halaman_dan_rombel_tahun_lama_lewat_academic_year_id(): void
    {
        $w = $this->dunia();
        $b = $this->fxRombel($w['school'], $w['year'], 'VII-B');
        $this->siswa($w['school'], $w['rombel'], '0051110001');
        $this->siswa($w['school'], $b, '0051110002');
        $this->siswa($w['school'], $b, '0051110003', 'issued');

        $p2 = $this->list($w['school'], '?per_page=1&page=2')->assertStatus(200);
        $this->assertSame('VII-B', $p2->json('data.0.name'));
        $this->assertSame(2, $p2->json('data.0.student_count'));
        $this->assertSame(1, $p2->json('data.0.qr_pending_count'));

        $old = AcademicYear::create([
            'school_id' => $w['school']->id, 'name' => '2025/2026', 'start_date' => '2025-07-01',
            'end_date' => '2026-06-30', 'is_active' => false,
        ]);
        $r = Rombel::create(['school_id' => $w['school']->id, 'academic_year_id' => $old->id, 'name' => 'IX-A', 'grade_level' => 9]);
        $this->siswa($w['school'], $r, '0051110004');

        // Keputusan 13 Des 2026 (opsi C): rombel tahun ajaran lama tetap menghitung student_count, tetapi
        // qr_pending_count 0 karena kartu hanya untuk assignment pada Academic Year yang is_active.
        $item = $this->list($w['school'], "?academic_year_id={$old->id}")->assertStatus(200)->json('data.0');
        $this->assertSame(1, $item['student_count']);
        $this->assertSame(0, $item['qr_pending_count']);
    }

    /** @test */
    public function siswa_dengan_assignment_aktif_di_tahun_lama_dan_baru_dihitung_pending_hanya_di_rombel_tahun_aktif(): void
    {
        $w = $this->dunia();
        $baru = $this->siswa($w['school'], $w['rombel'], '0051110001');

        $old = AcademicYear::create([
            'school_id' => $w['school']->id, 'name' => '2025/2026', 'start_date' => '2025-07-01',
            'end_date' => '2026-06-30', 'is_active' => false,
        ]);
        $lama = Rombel::create(['school_id' => $w['school']->id, 'academic_year_id' => $old->id, 'name' => 'VI-A', 'grade_level' => 6]);
        $this->fxStudentAssignment($baru, $lama); // assignment tahun lama masih 'active'

        $aktif = $this->list($w['school'])->assertStatus(200)->json('data.0');
        $this->assertSame(1, $aktif['student_count']);
        $this->assertSame(1, $aktif['qr_pending_count']);

        $tahunLama = $this->list($w['school'], "?academic_year_id={$old->id}")->assertStatus(200)->json('data.0');
        $this->assertSame(1, $tahunLama['student_count']);
        $this->assertSame(0, $tahunLama['qr_pending_count']);
    }

    /** @test */
    public function hanya_baca_tidak_mengubah_qr_dan_tidak_menulis_audit_dan_role_lain_tetap_403(): void
    {
        $w = $this->dunia();
        $s = $this->siswa($w['school'], $w['rombel'], '0051110001');
        $hm = $this->fxHeadmaster($w['school'], '3001');
        $teacher = $this->fxTeacher($w['school'], '1001');

        $this->list($w['school'])->assertStatus(200);

        $this->assertNull(QrToken::where('student_id', $s->id)->first()->regenerated_at);
        $this->assertSame(0, AuditLog::count());

        foreach ([$hm, $teacher, $s->user] as $user) {
            auth()->forgetGuards();
            $token = $this->fxToken($user);
            auth()->forgetGuards();
            $this->getJson("/api/v1/schools/{$w['school']->id}/rombels", ['Authorization' => "Bearer {$token}"])->assertStatus(403);
        }
    }
}
