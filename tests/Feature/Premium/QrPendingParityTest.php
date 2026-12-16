<?php

namespace Tests\Feature\Premium;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\QrToken;
use App\Models\Rombel;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSchoolFixtures;
use Tests\TestCase;

// FEAT-TEST-002 (temuan T-6 FEAT-REVIEW-001): PARITAS lintas fitur antara
//   (a) qr_pending_count pada GET /schools/{school_id}/rombels (FEAT-ADMIN-003, Super Admin), dan
//   (b) kartu yang benar-benar diterbitkan POST /rombels/{id}/qr-cards (FEAT-QR-001 + FEAT-ADMIN-001 opsi C).
// Keduanya dihitung oleh kode yang berbeda (agregat SQL vs query Eloquent); test ini mengunci supaya tidak
// berpisah. Hanya berkas test; tanpa mengubah kode aplikasi dan tanpa mengubah asersi test lain.
//
// STATUS EKSEKUSI: lihat docs/team-log/FEAT-TEST-002.md.
class QrPendingParityTest extends TestCase
{
    use RefreshDatabase, CreatesSchoolFixtures;

    private ?User $saUser = null;

    private function sa(): User
    {
        return $this->saUser ??= $this->fxSuperAdmin('sa_t002');
    }

    private function req(User $user, string $method, string $uri)
    {
        auth()->forgetGuards();
        $token = $this->fxToken($user);
        auth()->forgetGuards();

        return $this->json($method, $uri, [], ['Authorization' => "Bearer {$token}"]);
    }

    /** Item rombel dari daftar Super Admin (pada tahun ajaran yang diminta; bawaan = tahun aktif). */
    private function item(School $school, Rombel $rombel, ?AcademicYear $year = null): array
    {
        $query = $year ? "?academic_year_id={$year->id}" : '';
        $data = $this->req($this->sa(), 'GET', "/api/v1/schools/{$school->id}/rombels{$query}")->assertStatus(200)->json('data');
        $item = collect($data)->firstWhere('id', $rombel->id);

        $this->assertNotNull($item, 'rombel harus muncul pada daftar tahun ajaran itu');

        return $item;
    }

    private function cards(User $user, Rombel $rombel)
    {
        return $this->req($user, 'POST', "/api/v1/rombels/{$rombel->id}/qr-cards");
    }

    /** $qr: 'pending' (baris ada, regenerated_at null) | 'issued' | 'none' (tanpa baris qr_tokens). */
    private function siswa(School $school, Rombel $rombel, string $nisn, string $qr = 'pending', string $status = 'active'): Student
    {
        $student = $this->fxStudent($school, $nisn)->student;
        $student->update(['status' => $status, 'fullname' => 'Siswa ' . $nisn]);
        $this->fxStudentAssignment($student, $rombel);
        $this->qr($student, $qr);

        return $student->fresh();
    }

    private function qr(Student $student, string $qr): void
    {
        if ($qr !== 'none') {
            QrToken::create([
                'student_id'     => $student->id,
                'token_hash'     => Hash::make((string) Str::uuid()),
                'regenerated_at' => $qr === 'issued' ? now() : null,
            ]);
        }
    }

    /** Sekolah dengan tahun ajaran LAMA (tidak aktif) dan tahun ajaran AKTIF, masing-masing satu rombel. */
    private function duaTahun(string $name = 'SD Dua Tahun'): array
    {
        $school = School::create(['name' => $name]);
        $lama = $this->fxAcademicYear($school, '2025/2026');
        $lama->update(['is_active' => false]);
        $baru = $this->fxAcademicYear($school, '2026/2027');

        return [
            'school'     => $school,
            'lama'       => $lama,
            'baru'       => $baru,
            'rombelLama' => $this->fxRombel($school, $lama, 'VI-A'),
            'rombelBaru' => $this->fxRombel($school, $baru, 'VII-A'),
        ];
    }

    /** @test */
    public function rombel_tahun_aktif_campuran_jumlah_kartu_sama_dengan_qr_pending_count(): void
    {
        $w = $this->duaTahun();
        $r = $w['rombelBaru'];

        $p1 = $this->siswa($w['school'], $r, '0071110001', 'pending');
        $p2 = $this->siswa($w['school'], $r, '0071110002', 'pending');
        $p3 = $this->siswa($w['school'], $r, '0071110003', 'none');               // tanpa baris qr_tokens: belum pernah
        $this->siswa($w['school'], $r, '0071110004', 'issued');                   // sudah punya QR: dilewati
        $in = $this->siswa($w['school'], $r, '0071110005', 'pending', 'inactive');
        $gr = $this->siswa($w['school'], $r, '0071110006', 'pending', 'graduated');
        $ended = $this->siswa($w['school'], $r, '0071110007', 'pending');
        $ended->studentClassAssignments()->update(['status' => 'ended']);        // assignment berakhir: di luar rombel

        $item = $this->item($w['school'], $r);
        $this->assertSame(6, $item['student_count']);
        $this->assertSame(3, $item['qr_pending_count']);

        $res = $this->cards($this->sa(), $r)->assertStatus(200);

        $this->assertSame($item['qr_pending_count'], count($res->json('data.cards')), 'paritas: kartu terbit = qr_pending_count');
        $this->assertSame($item['qr_pending_count'], $res->json('meta.total'));
        $this->assertSame(1, $res->json('meta.skipped_already_issued'));
        $this->assertEqualsCanonicalizing(
            [$p1->id, $p2->id, $p3->id],
            array_column($res->json('data.cards'), 'student_id'),
        );

        // Siswa inactive/graduated/berakhir tidak tersentuh sama sekali.
        foreach ([$in, $gr, $ended] as $s) {
            $this->assertNull(QrToken::where('student_id', $s->id)->value('regenerated_at'), "token {$s->nisn} harus tidak berubah");
        }

        // Setelah diterbitkan: tidak ada yang pending, jumlah siswa tidak berubah, dan tidak ada kartu tersisa.
        $after = $this->item($w['school'], $r);
        $this->assertSame(0, $after['qr_pending_count']);
        $this->assertSame(6, $after['student_count']);
    }

    /** @test */
    public function rombel_tahun_ajaran_lama_nol_pending_dan_kartu_kosong_token_tidak_berubah(): void
    {
        $w = $this->duaTahun();
        $r = $w['rombelLama'];

        $a = $this->siswa($w['school'], $r, '0071120001', 'pending');
        $b = $this->siswa($w['school'], $r, '0071120002', 'none');

        $item = $this->item($w['school'], $r, $w['lama']);
        $this->assertSame(2, $item['student_count'], 'student_count tidak dibatasi tahun ajaran');
        $this->assertSame(0, $item['qr_pending_count']);

        $res = $this->cards($this->sa(), $r)->assertStatus(200);

        $this->assertSame([], $res->json('data.cards'));
        $this->assertSame(0, $res->json('meta.total'));
        $this->assertSame($item['qr_pending_count'], $res->json('meta.total'), 'paritas: 0 = 0');

        $this->assertNull(QrToken::where('student_id', $a->id)->value('regenerated_at'));
        $this->assertSame(0, QrToken::where('student_id', $b->id)->count(), 'tanpa baris qr_tokens tetap tanpa baris');
        $this->assertSame(0, AuditLog::where('action', 'qr_regenerate')->count());
    }

    /** @test */
    public function sekolah_tanpa_tahun_ajaran_aktif_nol_pending_dan_kartu_kosong(): void
    {
        $school = School::create(['name' => 'SD Tanpa Tahun Aktif']);
        $lama = $this->fxAcademicYear($school, '2025/2026');
        $lama->update(['is_active' => false]);
        $r = $this->fxRombel($school, $lama, 'VI-A');
        $this->siswa($school, $r, '0071130001', 'pending');

        // Bawaan (tanpa tahun aktif) = daftar kosong; dengan academic_year_id eksplisit rombel muncul.
        $this->assertSame([], $this->req($this->sa(), 'GET', "/api/v1/schools/{$school->id}/rombels")->assertStatus(200)->json('data'));

        $item = $this->item($school, $r, $lama);
        $this->assertSame(0, $item['qr_pending_count']);

        $res = $this->cards($this->sa(), $r)->assertStatus(200);
        $this->assertSame([], $res->json('data.cards'));
        $this->assertSame($item['qr_pending_count'], $res->json('meta.total'));
    }

    /** @test */
    public function siswa_dengan_assignment_aktif_di_dua_tahun_dihitung_sekali_hanya_di_rombel_tahun_aktif(): void
    {
        $w = $this->duaTahun();

        $dua = $this->siswa($w['school'], $w['rombelBaru'], '0071140001', 'pending');   // assignment tahun aktif
        $this->fxStudentAssignment($dua, $w['rombelLama']);                              // + assignment aktif tahun lama
        $biasa = $this->siswa($w['school'], $w['rombelBaru'], '0071140002', 'none');

        $baru = $this->item($w['school'], $w['rombelBaru']);
        $lama = $this->item($w['school'], $w['rombelLama'], $w['lama']);

        $this->assertSame(2, $baru['qr_pending_count']);
        $this->assertSame(0, $lama['qr_pending_count']);
        $this->assertSame(1, $lama['student_count']);
        $this->assertSame(2, $baru['qr_pending_count'] + $lama['qr_pending_count'], 'dihitung sekali di seluruh rombel');

        $resLama = $this->cards($this->sa(), $w['rombelLama'])->assertStatus(200);
        $this->assertSame([], $resLama->json('data.cards'));
        $this->assertSame($lama['qr_pending_count'], $resLama->json('meta.total'));
        $this->assertNull(QrToken::where('student_id', $dua->id)->value('regenerated_at'), 'rombel lama tidak menerbitkan');

        $resBaru = $this->cards($this->sa(), $w['rombelBaru'])->assertStatus(200);
        $ids = array_column($resBaru->json('data.cards'), 'student_id');
        $this->assertSame($baru['qr_pending_count'], count($ids));
        $this->assertEqualsCanonicalizing([$dua->id, $biasa->id], $ids);
        $this->assertSame(count($ids), count(array_unique($ids)), 'siswa dua-tahun muncul satu kali');

        // Setelah terbit, kedua rombel 0 pending.
        $this->assertSame(0, $this->item($w['school'], $w['rombelBaru'])['qr_pending_count']);
        $this->assertSame(0, $this->item($w['school'], $w['rombelLama'], $w['lama'])['qr_pending_count']);
    }

    /** @test */
    public function teacher_menerbitkan_jumlah_kartu_yang_sama_dengan_qr_pending_count_rombelnya(): void
    {
        $w = $this->duaTahun('SD Teacher');
        $r = $w['rombelBaru'];
        $guru = $this->fxTeacher($w['school'], '7001');
        $this->fxTeacherAssignment($guru->teacher, $r);

        $this->siswa($w['school'], $r, '0071150001', 'pending');
        $this->siswa($w['school'], $r, '0071150002', 'none');
        $this->siswa($w['school'], $r, '0071150003', 'issued');
        $this->siswa($w['school'], $r, '0071150004', 'pending', 'inactive');

        $item = $this->item($w['school'], $r);
        $this->assertSame(2, $item['qr_pending_count']);

        $res = $this->cards($guru, $r)->assertStatus(200);
        $this->assertSame($item['qr_pending_count'], count($res->json('data.cards')));
        $this->assertSame($item['qr_pending_count'], $res->json('meta.total'));
        $this->assertSame(0, $this->item($w['school'], $r)['qr_pending_count']);
    }

    /** @test */
    public function menerbitkan_di_satu_sekolah_tidak_mengubah_qr_pending_count_sekolah_lain(): void
    {
        $a = $this->duaTahun('SD A');
        $b = $this->duaTahun('SD B');

        $this->siswa($a['school'], $a['rombelBaru'], '0071160001', 'pending');
        $this->siswa($b['school'], $b['rombelBaru'], '0071160002', 'pending');
        $this->siswa($b['school'], $b['rombelBaru'], '0071160003', 'none');

        $this->assertSame(1, $this->item($a['school'], $a['rombelBaru'])['qr_pending_count']);
        $this->assertSame(2, $this->item($b['school'], $b['rombelBaru'])['qr_pending_count']);

        $res = $this->cards($this->sa(), $a['rombelBaru'])->assertStatus(200);
        $this->assertSame(1, $res->json('meta.total'));

        $this->assertSame(0, $this->item($a['school'], $a['rombelBaru'])['qr_pending_count']);
        $this->assertSame(2, $this->item($b['school'], $b['rombelBaru'])['qr_pending_count'], 'sekolah lain tidak tersentuh');
    }
}
