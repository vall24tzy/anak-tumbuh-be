<?php

namespace Tests\Feature\Student;

use App\Models\AcademicYear;
use App\Models\Student;
use App\Services\Premium\PremiumResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

/**
 * FEAT-ADMIN-004 (K2; addendum Contract Student-Import-AllOrNothing bagian 6): GET /students untuk Super Admin.
 * Kesetaraan filter premium dengan evaluate() diuji terpisah di Premium/PremiumListFilterEquivalenceTest.
 */
class StudentListSuperAdminTest extends TestCase
{
    use PremiumTestHelpers;
    use RefreshDatabase;

    private array $w;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->w = $this->world();
        $this->rename($this->w['student'], 'Andi Pratama');
    }

    // ---------------------------------------------------------------- filter

    /** @test */
    public function filter_school_id_dan_meta_total_mengikuti_filter(): void
    {
        $other = $this->fxSchool('SD Lain');
        $b = $this->extraStudent($other, '8001');
        $c = $this->extraStudent($other, '8002');

        $this->assertSame([$this->w['student']->id, $b->id, $c->id], $this->ids(''));
        $this->assertSame([$b->id, $c->id], $this->ids("school_id={$other->id}"));
        $this->assertSame(2, $this->list("school_id={$other->id}")->json('meta.total'));

        $empty = $this->fxSchool('SD Kosong');
        $this->assertSame([], $this->ids("school_id={$empty->id}"));
        $this->assertSame(0, $this->list("school_id={$empty->id}")->json('meta.total'));
    }

    /** @test */
    public function filter_rombel_id_hanya_assignment_active_pada_tahun_ajaran_mana_pun(): void
    {
        $school = $this->w['school'];
        $rombel = $this->fxRombel($school, $this->w['year'], 'VII-B');
        $active = $this->extraStudent($school, '8001', $rombel);
        $ended = $this->extraStudent($school, '8002');
        $this->fxStudentAssignment($ended, $rombel)->update(['status' => 'ended']);

        $oldRombel = $this->fxRombel($school, $this->inactiveYear(), 'LAMA');
        $old = $this->extraStudent($school, '8003', $oldRombel);

        $this->assertSame([$active->id], $this->ids("rombel_id={$rombel->id}"));

        // Dua definisi `rombel` yang sengaja berbeda: filter = assignment active di rombel itu (tahun apa pun),
        // field item = assignment aktif pada tahun ajaran AKTIF.
        $this->assertSame([$old->id], $this->ids("rombel_id={$oldRombel->id}"));
        $this->assertNull($this->list("rombel_id={$oldRombel->id}")->json('data.0.rombel'));
    }

    /** @test */
    public function filter_q_nama_mengandung_tanpa_membedakan_huruf_dan_nisn_diawali(): void
    {
        $school = $this->w['school'];
        $sari = $this->named($school, '77001', 'Sari Dewi');
        $budi = $this->named($school, '11177', 'Budi Sartono');

        $this->assertSame([$sari->id, $budi->id], $this->ids('q=SAR'));
        $this->assertSame([$sari->id], $this->ids('q=ri%20de'));
        // '77' mengandung: NISN 11177 TIDAK cocok (bukan awalan).
        $this->assertSame([$sari->id], $this->ids('q=77'));
        $this->assertSame([$budi->id], $this->ids('q=111'));
        $this->assertSame([], $this->ids('q=zz'));
    }

    /** @test */
    public function filter_q_membaca_wildcard_secara_harfiah(): void
    {
        $school = $this->w['school'];
        $percent = $this->named($school, '8001', 'Rani a% Satu');
        $plain = $this->named($school, '8002', 'Rani ab Dua');
        $underscore = $this->named($school, '8003', 'Kode x_y');
        $this->named($school, '8004', 'Kode xzy');
        $backslash = $this->named($school, '8005', 'Jalur c\\d');

        $this->assertSame([$percent->id], $this->ids('q=' . rawurlencode('a%')));
        $this->assertSame([$underscore->id], $this->ids('q=' . rawurlencode('x_y')));
        $this->assertSame([$backslash->id], $this->ids('q=' . rawurlencode('c\\d')));
        $this->assertSame([], $this->ids('q=' . rawurlencode('%%')));
        $this->assertSame([], $this->ids('q=' . rawurlencode('__')));
        // NISN: '80%' bukan pola "diawali 80".
        $this->assertSame([], $this->ids('q=' . rawurlencode('80%')));
        $this->assertSame(5, $this->list('q=80')->json('meta.total'));
        $this->assertNotContains($plain->id, $this->ids('q=' . rawurlencode('a%')));
    }

    /** @test */
    public function seluruh_filter_digabung_dengan_and(): void
    {
        $school = $this->w['school'];
        $rombel = $this->w['rombel'];
        $other = $this->fxSchool('SD Lain');

        $match = $this->named($school, '8001', 'Citra Ayu', $rombel);
        $this->named($school, '8002', 'Citra Bunga', $rombel);   // tidak premium
        $noRombel = $this->named($school, '8003', 'Citra Cahya'); // premium, tanpa rombel
        $elsewhere = $this->named($other, '8004', 'Citra Dewi');  // premium, sekolah lain

        foreach ([$match, $noRombel, $elsewhere] as $s) {
            $this->setUntil('students', $s->id, $this->t()->addDay());
        }

        $query = "school_id={$school->id}&rombel_id={$rombel->id}&q=citra&premium=active";
        $this->assertSame([$match->id], $this->ids($query));
        $this->assertSame(1, $this->list($query)->json('meta.total'));
        $this->assertSame([], $this->ids("school_id={$other->id}&rombel_id={$rombel->id}"));
    }

    // ---------------------------------------------------------------- bentuk item

    /** @test */
    public function item_super_admin_memuat_premium_sources_mentah_dan_rombel_di_akhir(): void
    {
        $student = $this->w['student'];
        $rombel = $this->w['rombel'];
        $expired = $this->t()->subDays(2);
        $rombelUntil = $this->t()->addDays(7);
        $this->setUntil('students', $student->id, $expired);
        $this->setUntil('rombels', $rombel->id, $rombelUntil);

        $row = $this->list('')->json('data.0');

        $this->assertSame(
            ['qr_regenerated_at', 'is_premium', 'premium_until', 'premium_sources', 'rombel'],
            array_slice(array_keys($row), -5),
        );
        $this->assertSame([
            'student' => PremiumResolver::iso($expired),
            'rombel'  => PremiumResolver::iso($rombelUntil),
            'school'  => null,
        ], $row['premium_sources']);
        $this->assertSame([
            'id'               => $rombel->id,
            'name'             => 'VII-A',
            'grade_level'      => 7,
            'academic_year_id' => $this->w['year']->id,
        ], $row['rombel']);
    }

    /** @test */
    public function rombel_null_tanpa_assignment_atau_assignment_hanya_di_tahun_tidak_aktif(): void
    {
        $school = $this->w['school'];
        $none = $this->extraStudent($school, '8001');
        $old = $this->extraStudent($school, '8002', $this->fxRombel($school, $this->inactiveYear(), 'LAMA'));
        $ended = $this->extraStudent($school, '8003');
        $this->fxStudentAssignment($ended, $this->w['rombel'])->update(['status' => 'ended']);

        $rows = collect($this->list('')->json('data'))->keyBy('id');

        foreach ([$none, $old, $ended] as $s) {
            $this->assertArrayHasKey('rombel', $rows[$s->id]);
            $this->assertNull($rows[$s->id]['rombel']);
        }
    }

    /** @test */
    public function detail_siswa_tidak_memuat_kunci_rombel(): void
    {
        $data = $this->api('GET', "/api/v1/students/{$this->w['student']->id}", $this->w['sa'])
            ->assertOk()->json('data');

        $this->assertArrayNotHasKey('rombel', $data);
    }

    // ---------------------------------------------------------------- paginasi dan validasi

    /** @test */
    public function paginasi_urut_id_naik_dengan_per_page_maksimum_100(): void
    {
        foreach (range(1, 4) as $i) {
            $this->extraStudent($this->w['school'], "800{$i}");
        }

        $all = $this->ids('per_page=100');
        $sorted = $all;
        sort($sorted);
        $this->assertSame($sorted, $all);

        $page2 = $this->list('per_page=2&page=2&q=80');
        $this->assertSame(4, $page2->json('meta.total'));
        $this->assertSame(array_slice($all, 3, 2), array_column($page2->json('data'), 'id'));

        $this->list('per_page=101')->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    }

    /** @test */
    public function nilai_filter_tidak_valid_ditolak_422(): void
    {
        $this->list('q=ab')->assertOk();
        $this->list('q=' . str_repeat('a', 100))->assertOk();

        foreach ([
            'q=a', 'q=a%FF', 'q=' . str_repeat('a', 101), 'q=', 'q=%20%20', 'q[]=ab',
            'premium=x', 'premium=',
            'school_id=999999', 'school_id=abc', 'school_id=0', 'school_id=',
            'rombel_id=999999', 'rombel_id=abc',
        ] as $query) {
            $r = $this->list($query);
            $this->assertSame(422, $r->status(), $query);
            $this->assertSame('validation_failed', $r->json('error.code'), $query);
        }
    }

    // ---------------------------------------------------------------- role lain dan jumlah query

    /** @test */
    public function role_lain_parameter_diabaikan_dan_hasil_tidak_berubah(): void
    {
        $this->extraStudent($this->w['school'], '8001', $this->w['rombel']);
        $other = $this->fxSchool('SD Lain');
        $this->extraStudent($other, '8002');

        $queries = [
            "school_id={$other->id}&rombel_id={$this->w['rombel']->id}&q=zzz&premium=active",
            'school_id=999999&rombel_id=abc&q=a&premium=x',
            'q=&premium=&school_id[]=1',
        ];

        foreach (['hm', 'teacher', 'studentUser'] as $role) {
            $base = $this->api('GET', '/api/v1/students', $this->w[$role])->assertOk()->json();

            foreach ($base['data'] as $row) {
                $this->assertArrayNotHasKey('premium_sources', $row, $role);
                $this->assertArrayNotHasKey('rombel', $row, $role);
            }

            foreach ($queries as $query) {
                $r = $this->api('GET', "/api/v1/students?{$query}", $this->w[$role])->assertOk();
                $this->assertSame($base, $r->json(), "{$role}: {$query}");
            }
        }
    }

    /** @test */
    public function jumlah_query_tetap_saat_jumlah_baris_naik(): void
    {
        $query = 'per_page=100&q=siswa&premium=inactive';
        $this->addStudentsWithRombels(2);
        [$fewRows, $fewQueries] = $this->measure($query);

        $this->addStudentsWithRombels(28);
        [$manyRows, $manyQueries] = $this->measure($query);

        $this->assertSame(2, $fewRows);
        $this->assertSame(30, $manyRows);
        $this->assertSame($fewQueries, $manyQueries);
    }

    // ---------------------------------------------------------------- pembantu

    private int $seq = 90000;

    private function addStudentsWithRombels(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $nisn = (string) $this->seq++;
            $school = $this->fxSchool("SD {$nisn}");
            $year = $this->fxAcademicYear($school);
            $this->extraStudent($school, $nisn, $this->fxRombel($school, $year, "R {$nisn}"));
        }
    }

    /** @return array{0: int, 1: int} jumlah baris respons dan jumlah query */
    private function measure(string $query): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = count($this->list($query)->assertOk()->json('data'));
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$rows, $queries];
    }

    private function list(string $query)
    {
        return $this->api('GET', '/api/v1/students' . ($query === '' ? '' : "?{$query}"), $this->w['sa']);
    }

    private function ids(string $query): array
    {
        return array_column($this->list($query)->assertOk()->json('data'), 'id');
    }

    private function rename(Student $student, string $name): void
    {
        DB::table('students')->where('id', $student->id)->update(['fullname' => $name]);
    }

    private function named($school, string $nisn, string $name, $rombel = null): Student
    {
        $student = $this->extraStudent($school, $nisn, $rombel);
        $this->rename($student, $name);

        return $student;
    }

    private function inactiveYear(): AcademicYear
    {
        return AcademicYear::create([
            'school_id' => $this->w['school']->id, 'name' => '2025/2026',
            'start_date' => '2025-07-01', 'end_date' => '2026-06-30', 'is_active' => false,
        ]);
    }
}
