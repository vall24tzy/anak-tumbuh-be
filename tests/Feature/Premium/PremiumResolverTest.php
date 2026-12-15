<?php

namespace Tests\Feature\Premium;

use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\StudentClassAssignment;
use App\Services\Premium\PremiumResolver;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PREM-001 (addendum FEAT-Premium bagian 1 dan 6): aturan premium di PremiumResolver. Waktu T dikirim eksplisit
// (parameter $at), jadi hasil tidak bergantung jam server.
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP; jalankan php artisan test lalu laporkan hasilnya.

class PremiumResolverTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers;

    private function resolver(): PremiumResolver
    {
        return app(PremiumResolver::class);
    }

    /** @test */
    public function delapan_kombinasi_siswa_rombel_sekolah_dan_efektif_memilih_yang_terbesar(): void
    {
        $w = $this->world();
        $t = $this->t();

        // Nilai aktif dibuat BERBEDA per tingkat supaya "terbesar di antara yang aktif" terbukti.
        $value = ['student' => $t->addDays(10), 'rombel' => $t->addDays(30), 'school' => $t->addDays(20)];

        for ($mask = 0; $mask < 8; $mask++) {
            $on = ['student' => (bool) ($mask & 1), 'rombel' => (bool) ($mask & 2), 'school' => (bool) ($mask & 4)];

            $this->setUntil('students', $w['student']->id, $on['student'] ? $value['student'] : null);
            $this->setUntil('rombels', $w['rombel']->id, $on['rombel'] ? $value['rombel'] : null);
            $this->setUntil('schools', $w['school']->id, $on['school'] ? $value['school'] : null);

            $status = $this->resolver()->statusForStudent($w['student'], $t);

            $expected = null;
            foreach ($value as $tier => $v) {
                if ($on[$tier] && ($expected === null || $v->greaterThan($expected))) {
                    $expected = $v;
                }
            }

            $this->assertSame($expected !== null, $status->isPremium, "mask {$mask}: is_premium");
            $this->assertSame(PremiumResolver::iso($expected), PremiumResolver::iso($status->effectiveUntil), "mask {$mask}: efektif");
        }
    }

    /** @test */
    public function siswa_tanpa_assignment_aktif_hanya_dinilai_dari_tingkat_siswa_dan_sekolah(): void
    {
        $w = $this->world();
        $t = $this->t();

        StudentClassAssignment::where('student_id', $w['student']->id)->update(['status' => 'ended']);
        $this->setUntil('rombels', $w['rombel']->id, $t->addDays(30));

        $status = $this->resolver()->statusForStudent($w['student'], $t);
        $this->assertFalse($status->isPremium);
        $this->assertNull($status->sources['rombel']);

        $this->setUntil('schools', $w['school']->id, $t->addDays(5));
        $status = $this->resolver()->statusForStudent($w['student'], $t);
        $this->assertTrue($status->isPremium);
        $this->assertSame(PremiumResolver::iso($t->addDays(5)), PremiumResolver::iso($status->effectiveUntil));
    }

    /** @test */
    public function pindah_rombel_mengikuti_premium_rombel_baru(): void
    {
        $w = $this->world();
        $t = $this->t();
        $rombelB = $this->fxRombel($w['school'], $w['year'], 'VII-B');

        $this->setUntil('rombels', $w['rombel']->id, $t->addDays(30)); // rombel lama premium
        $this->assertTrue($this->resolver()->statusForStudent($w['student'], $t)->isPremium);

        // Pindah ke B (assignment lama ended, assignment baru active di tahun ajaran yang sama).
        StudentClassAssignment::where('student_id', $w['student']->id)->update(['status' => 'ended']);
        $this->fxStudentAssignment($w['student'], $rombelB);
        $this->assertFalse($this->resolver()->statusForStudent($w['student'], $t)->isPremium, 'premium rombel lama tidak terbawa');

        $this->setUntil('rombels', $rombelB->id, $t->addDays(7));
        $status = $this->resolver()->statusForStudent($w['student'], $t);
        $this->assertTrue($status->isPremium);
        $this->assertSame(PremiumResolver::iso($t->addDays(7)), PremiumResolver::iso($status->effectiveUntil));
    }

    /** @test */
    public function rombel_tahun_ajaran_yang_tidak_aktif_tidak_dihitung(): void
    {
        $w = $this->world();
        $t = $this->t();

        $oldYear = AcademicYear::create([
            'school_id' => $w['school']->id, 'name' => '2025/2026',
            'start_date' => '2025-07-01', 'end_date' => '2026-06-30', 'is_active' => false,
        ]);
        $oldRombel = $this->fxRombel($w['school'], $oldYear, 'VI-A');

        // Siswa punya assignment aktif di tahun aktif (rombel TIDAK premium) DAN di tahun lama (rombel premium).
        $this->fxStudentAssignment($w['student'], $oldRombel);
        $this->setUntil('rombels', $oldRombel->id, $t->addDays(30));

        $status = $this->resolver()->statusForStudent($w['student'], $t);

        $this->assertFalse($status->isPremium);
        $this->assertNull($status->sources['rombel'], 'rombel tahun lama tidak boleh terbaca');

        // Premium rombel tahun aktif tidak terbawa ke rombel tahun berikutnya: hanya rombel tahun aktif yang dinilai.
        $this->setUntil('rombels', $w['rombel']->id, $t->addDays(3));
        $this->assertTrue($this->resolver()->statusForStudent($w['student'], $t)->isPremium);
    }

    /** @test */
    public function batas_tepat_sama_dengan_T_tidak_aktif_dan_satu_detik_lebih_aktif(): void
    {
        $w = $this->world();
        $t = $this->t();

        $this->setUntil('students', $w['student']->id, $t);
        $this->assertFalse($this->resolver()->statusForStudent($w['student'], $t)->isPremium, 'tepat sama dengan T = tidak aktif');
        $this->assertNull($this->resolver()->statusForStudent($w['student'], $t)->effectiveUntil);

        $this->setUntil('students', $w['student']->id, $t->addSecond());
        $status = $this->resolver()->statusForStudent($w['student'], $t);
        $this->assertTrue($status->isPremium, 'T + 1 detik = aktif');
        $this->assertSame(PremiumResolver::iso($t->addSecond()), PremiumResolver::iso($status->effectiveUntil));

        // Dan pada T yang digeser maju melewati nilai itu, premium berhenti tanpa penjadwal.
        $this->assertFalse($this->resolver()->statusForStudent($w['student'], $t->addSeconds(2))->isPremium);
    }

    /** @test */
    public function nilai_kedaluwarsa_tidak_menentukan_efektif_tetapi_tetap_terbaca_di_sources(): void
    {
        $w = $this->world();
        $t = $this->t();

        $this->setUntil('students', $w['student']->id, $t->subDay());      // sudah lewat
        $this->setUntil('schools', $w['school']->id, $t->addDays(5));      // aktif

        $status = $this->resolver()->statusForStudent($w['student'], $t);

        $this->assertTrue($status->isPremium);
        $this->assertSame(PremiumResolver::iso($t->addDays(5)), PremiumResolver::iso($status->effectiveUntil));
        $this->assertSame(PremiumResolver::iso($t->subDay()), $status->sourcesIso()['student'], 'sources memuat nilai mentah termasuk yang lewat');
    }

    /** @test */
    public function premium_sekolah_lain_tidak_memengaruhi_siswa(): void
    {
        $w = $this->world();
        $t = $this->t();
        $other = $this->fxSchool('SD Lain');
        $this->setUntil('schools', $other->id, $t->addDays(30));

        $this->assertFalse($this->resolver()->statusForStudent($w['student'], $t)->isPremium);
    }

    /** @test */
    public function id_siswa_yang_tidak_ada_tidak_muncul_pada_hasil_daftar(): void
    {
        $w = $this->world();

        $map = $this->resolver()->statusForStudents([$w['student']->id, 999999], $this->t());

        $this->assertSame([$w['student']->id], array_keys($map));
        $this->assertSame([], $this->resolver()->statusForStudents([], $this->t()));
    }

    /** @test */
    public function attach_memakai_satu_query_berapa_pun_jumlah_siswa(): void
    {
        // attach() dipanggil tanpa $at (memakai jam sekarang): bekukan waktu supaya fixture T+5 hari tidak kedaluwarsa.
        $this->freezeNow();
        $w = $this->world();
        $this->setUntil('schools', $w['school']->id, $this->t()->addDays(5));

        $count = function (array $students): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->resolver()->attach($students);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $one = $count([$w['student']]);

        $many = [$w['student']];
        foreach (['3101', '3102', '3103', '3104', '3105'] as $nisn) {
            $many[] = $this->extraStudent($w['school'], $nisn, $w['rombel']);
        }

        $this->assertSame($one, $count($many), 'jumlah query harus sama untuk 1 dan 6 siswa');
        $this->assertSame(1, $one);

        foreach ($many as $s) {
            $this->assertTrue($s->getRelation('premiumStatus')->isPremium);
        }
    }

    /** @test */
    public function konversi_waktu_utc_detik_penuh_dan_akhiran_z(): void
    {
        $this->assertNull(PremiumResolver::parseUtc(null));
        $this->assertNull(PremiumResolver::iso(null));
        $this->assertNull(PremiumResolver::isoFromDb(null));

        $this->assertSame('2027-01-31T16:59:59Z', PremiumResolver::isoFromDb('2027-01-31 16:59:59'));
        $this->assertSame('2027-01-31T16:59:59Z', PremiumResolver::isoFromDb('2027-01-31 16:59:59.123456'));

        $withOffset = CarbonImmutable::parse('2027-02-01T00:00:00+07:00');
        $this->assertSame('2027-01-31 17:00:00', PremiumResolver::toDb($withOffset));
        $this->assertSame('2027-01-31T17:00:00Z', PremiumResolver::iso($withOffset));
    }
}
