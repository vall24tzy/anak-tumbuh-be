<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// FEAT-PAY-001 (DB-Design-v1.5-Errata-FEAT-Payment bagian 1.1; KP-4): paket premium. Harga dan durasi dikelola
// Super Admin lewat API (tanpa deploy); tidak ada DELETE (paket dinonaktifkan agar pesanan lama tetap merujuk
// paket yang sama). Uang: bilangan bulat rupiah. Waktu: timestamp tanpa zona, nilai UTC.
//
// CHECK hanya dipasang pada PostgreSQL (target produksi); ALTER ... ADD CONSTRAINT tidak ada di SQLite.
// URUTAN RILIS: migrasi lewat session pooler 5432 (DB_DIRECT_URL) SEBELUM deploy kode (pola F-31), sesudah
// migration `entity_*` (FEAT-AUDIT-001) dan `premium_until` (FEAT-PREM-001). Aman dijalankan ulang.

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('premium_plans')) {
            return;
        }

        Schema::create('premium_plans', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 100);
            $t->integer('duration_days');
            $t->bigInteger('price_idr');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE premium_plans ADD CONSTRAINT ck_premium_plans_duration CHECK (duration_days BETWEEN 1 AND 3650)');
            DB::statement('ALTER TABLE premium_plans ADD CONSTRAINT ck_premium_plans_price CHECK (price_idr > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('premium_plans');
    }
};
