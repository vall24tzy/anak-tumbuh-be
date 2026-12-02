<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// FEAT-SCHOOL-001 (DB Design v1.5 Errata FEAT bagian 1; SoT-Amendment-FEAT DF-06 dan bagian 7):
// schools.kecamatan dan schools.kabupaten, masing-masing varchar(100) NULL. Sekolah yang sudah ada bernilai NULL
// pada keduanya; tidak ada backfill, tidak ada constraint, tidak ada indeks. Kolom `premium_until` (FEAT-PREM-001)
// dan perubahan `audit_logs` (FEAT-AUDIT-001) BUKAN bagian migration ini. Kolom nullable tanpa bawaan wajib,
// sehingga kode lama tetap berjalan selama jeda antara migrasi dan deploy.

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->string('kecamatan', 100)->nullable();
            $table->string('kabupaten', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn(['kecamatan', 'kabupaten']);
        });
    }
};
