<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// FEAT-PAY-001 (DB-Design-v1.5-Errata-FEAT-Payment bagian 1.2, 3): pesanan premium mandiri. Pesanan menyimpan
// SALINAN paket (plan_code, plan_name, duration_days, amount_idr): perubahan harga atau durasi paket hanya berlaku
// untuk pesanan baru. Tidak ada kolom untuk data kartu, nama/kontak pembayar, atau payload mentah webhook (DF-16).
//
// Invarian di DB: satu pesanan `pending` per (siswa, paket); gateway_order_id unik; status terbatas empat nilai;
// C-8b (review DOC-003, disetujui Pemilik 10 Des 2026): pesanan `paid` WAJIB punya paid_at dan activated_until
// (aktivasi menulis keduanya dalam satu UPDATE bersama status, jadi tidak ada keadaan setengah jadi).
// CHECK hanya pada PostgreSQL. Rilis: sama dengan migration premium_plans (sebelum deploy kode). Aman dijalankan ulang.

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('premium_orders') || !Schema::hasTable('premium_plans')) {
            return;
        }

        Schema::create('premium_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $t->foreignId('plan_id')->constrained('premium_plans')->restrictOnDelete();
            $t->string('plan_code', 30);
            $t->string('plan_name', 100);
            $t->integer('duration_days');
            $t->bigInteger('amount_idr');
            $t->string('status', 20)->default('pending');
            $t->string('gateway', 30);
            $t->string('gateway_order_id', 64)->unique();
            $t->string('gateway_reference', 100)->nullable();
            $t->string('payment_url', 2048)->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('activated_from')->nullable();
            $t->timestamp('activated_until')->nullable();
            $t->timestamp('gateway_checked_at')->nullable();
            $t->string('failure_reason', 30)->nullable();
            $t->timestamps();
        });

        DB::statement(
            'CREATE UNIQUE INDEX uq_premium_orders_one_pending_per_student_plan ' .
            "ON premium_orders (student_id, plan_id) WHERE status = 'pending'"
        );
        DB::statement('CREATE INDEX idx_premium_orders_student_created ON premium_orders (student_id, created_at DESC)');
        DB::statement('CREATE INDEX idx_premium_orders_status_created ON premium_orders (status, created_at DESC)');
        DB::statement(
            'CREATE INDEX idx_premium_orders_gateway_reference ON premium_orders (gateway, gateway_reference) ' .
            'WHERE gateway_reference IS NOT NULL'
        );

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE premium_orders ADD CONSTRAINT ck_premium_orders_status CHECK (status IN ('pending','paid','expired','failed'))");
            DB::statement('ALTER TABLE premium_orders ADD CONSTRAINT ck_premium_orders_amount CHECK (amount_idr > 0)');
            DB::statement(
                "ALTER TABLE premium_orders ADD CONSTRAINT ck_premium_orders_paid_complete " .
                "CHECK (status <> 'paid' OR (paid_at IS NOT NULL AND activated_until IS NOT NULL))"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('premium_orders');
    }
};
