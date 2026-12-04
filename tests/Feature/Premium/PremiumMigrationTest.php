<?php

namespace Tests\Feature\Premium;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PREM-001 (DB-Design-v1.5-Errata-FEAT bagian 1, 2, 5): kolom premium_until pada students, rombels, schools:
// timestamp tanpa zona waktu, nullable, tanpa bawaan, tanpa indeks baru; migration bisa dijalankan ulang dan dibalik.
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP; jalankan php artisan test lalu laporkan hasilnya.

class PremiumMigrationTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers;

    private const MIGRATION = 'migrations/2026_12_04_100000_add_premium_until_to_students_rombels_schools.php';
    private const TABLES = ['students', 'rombels', 'schools'];

    /** @test */
    public function skema_tiga_tabel_timestamp_tanpa_zona_nullable_tanpa_bawaan(): void
    {
        foreach (self::TABLES as $table) {
            $col = DB::selectOne(
                "SELECT data_type, is_nullable, column_default FROM information_schema.columns
                 WHERE table_name = ? AND column_name = 'premium_until'",
                [$table]
            );

            $this->assertNotNull($col, "{$table}.premium_until tidak ada");
            $this->assertSame('timestamp without time zone', $col->data_type, $table);
            $this->assertSame('YES', $col->is_nullable, $table);
            $this->assertNull($col->column_default, $table);
        }
    }

    /** @test */
    public function tidak_ada_indeks_baru_pada_premium_until(): void
    {
        $rows = DB::select("SELECT indexname FROM pg_indexes WHERE schemaname = current_schema() AND indexdef ILIKE '%premium_until%'");

        $this->assertSame([], $rows);
    }

    /** @test */
    public function data_baru_dan_lama_bernilai_null_tidak_ada_premium_dan_tanpa_backfill(): void
    {
        $w = $this->world();

        $this->assertNull($this->rawUntil('students', $w['student']->id));
        $this->assertNull($this->rawUntil('rombels', $w['rombel']->id));
        $this->assertNull($this->rawUntil('schools', $w['school']->id));
    }

    /** @test */
    public function migration_down_lalu_up_dan_up_ulang_aman(): void
    {
        $migration = require database_path(self::MIGRATION);

        $migration->down();
        foreach (self::TABLES as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'premium_until'), "{$table} setelah down");
        }

        $migration->down(); // idempoten

        $migration->up();
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'premium_until'), "{$table} setelah up");
        }

        $migration->up(); // idempoten: kolom sudah ada, tidak melempar
        $this->assertTrue(Schema::hasColumn('schools', 'premium_until'));
    }
}
