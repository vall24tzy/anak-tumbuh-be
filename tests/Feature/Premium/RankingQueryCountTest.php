<?php

namespace Tests\Feature\Premium;

use App\Models\User;
use Database\Seeders\GamificationLevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PREM-002 (tindak lanjut pemeriksaan pembanding 13 Des 2026): mengunci bahwa jumlah query ranking untuk pemanggil
// STUDENT tidak tumbuh per baris, pada kedua endpoint (rombel dan angkatan) dan pada ketiga tingkat premium (siswa,
// rombel, sekolah; masing-masing memakai jalur predikat yang berbeda). Pola sama dengan test jumlah query lain di repo:
// bandingkan jumlah query pada sedikit baris dan banyak baris; yang dikunci adalah KESAMAAN, bukan angka mutlak.
//
// Satu request pembuka tidak dihitung: request pertama di satu proses test memakai satu query `users` lebih sedikit
// (pemanasan autentikasi); sesudahnya jumlah konstan.
//
// STATUS EKSEKUSI: dijalankan di sandbox (PHP 8.3.6, PostgreSQL 16) hanya sebagai pembanding; hasil lokal (PHP 8.3.30)
// belum ada.

class RankingQueryCountTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->seed(GamificationLevelSeeder::class);
    }

    /** Jumlah query dan jumlah baris pada satu request ranking milik $viewer. @return array{int, int} */
    private function measure(string $kind, User $viewer): array
    {
        $token = $this->fxToken(User::query()->findOrFail($viewer->id));
        $this->app['auth']->forgetGuards();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->json('GET', "/api/v1/rankings/{$kind}?per_page=100", [], ['Authorization' => "Bearer {$token}"]);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $response->assertStatus(200);

        return [$queries, count($response->json('data'))];
    }

    /** @return array<string, array{string}> */
    public static function tiers(): array
    {
        return ['tingkat siswa' => ['student'], 'tingkat rombel' => ['rombel'], 'tingkat sekolah' => ['school']];
    }

    /**
     * @test
     * @dataProvider tiers
     */
    public function jumlah_query_ranking_student_sama_untuk_sedikit_dan_banyak_baris(string $tier): void
    {
        $t = $this->t();
        $w = $this->world();
        $rombelB = $this->fxRombel($w['school'], $w['year'], 'VII-B'); // grade sama: ikut ranking angkatan

        // Penonton premium lewat tingkat yang diuji; semua siswa tambahan ikut premium lewat tingkat yang sama,
        // supaya baris yang TAMPIL ikut bertambah (bukan hanya kandidat).
        match ($tier) {
            'student' => $this->setUntil('students', $w['student']->id, $t->addDays(5)),
            'rombel'  => (function () use ($t, $w, $rombelB) {
                $this->setUntil('rombels', $w['rombel']->id, $t->addDays(5));
                $this->setUntil('rombels', $rombelB->id, $t->addDays(5));
            })(),
            'school'  => $this->setUntil('schools', $w['school']->id, $t->addDays(5)),
        };

        $addStudents = function (int $count) use ($tier, $t, $w, $rombelB): void {
            for ($i = 0; $i < $count; $i++) {
                $s = $this->extraStudent($w['school'], sprintf('58%08d', ++$this->n), $i % 2 === 0 ? $w['rombel'] : $rombelB);

                if ($tier === 'student') {
                    $this->setUntil('students', $s->id, $t->addDays(5));
                }
            }
        };

        $this->measure('rombel', $w['studentUser']); // pemanasan, tidak dihitung

        $addStudents(2);
        $small = ['rombel' => $this->measure('rombel', $w['studentUser']), 'angkatan' => $this->measure('angkatan', $w['studentUser'])];

        $addStudents(20);
        $large = ['rombel' => $this->measure('rombel', $w['studentUser']), 'angkatan' => $this->measure('angkatan', $w['studentUser'])];

        foreach (['rombel', 'angkatan'] as $kind) {
            $this->assertGreaterThan($small[$kind][1], $large[$kind][1], "{$tier}, {$kind}: jumlah baris yang tampil harus bertambah");
            $this->assertSame($small[$kind][0], $large[$kind][0], "{$tier}, {$kind}: jumlah query harus sama untuk {$small[$kind][1]} dan {$large[$kind][1]} baris");
        }
    }
}
