<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// FEAT-PREM-001 (DF-08, DF-14; DB-Design-v1.5-Errata-FEAT bagian 1): premium tiga tingkat.
// `premium_until` (timestamp tanpa zona waktu, nilai disimpan UTC) pada students, rombels, schools.
// NULL = tidak ada premium pada tingkat itu; nilai masa lalu boleh tersimpan dan berarti tidak aktif.
// Nullable tanpa bawaan wajib, tanpa indeks dan tanpa constraint baru (errata bagian 2): kode lama
// tetap berjalan selama jeda antara migrasi dan deploy. Tidak ada backfill (semua siswa non-premium).
//
// URUTAN RILIS: migrasi lewat session pooler 5432 (DB_DIRECT_URL) SEBELUM deploy kode.

return new class extends Migration
{
    private const TABLES = ['students', 'rombels', 'schools'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table) || Schema::hasColumn($table, 'premium_until')) {
                continue; // aman dijalankan ulang
            }

            Schema::table($table, function (Blueprint $t) {
                $t->timestamp('premium_until')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'premium_until')) {
                continue;
            }

            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn('premium_until');
            });
        }
    }
};
