<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// FEAT-PAY-002 (DB-Design-v1.5-Errata-FEAT-Payment bagian 1.3): idempotensi dan jejak penolakan webhook pembayaran.
// Hanya event dengan tanda tangan TERVERIFIKASI yang dicatat. Tidak ada kolom payload mentah, kontak, atau data kartu.
// Event ganda tidak menambah baris (bentrok pada UNIQUE (gateway, event_id)).
//
// CHECK hanya dipasang pada PostgreSQL. URUTAN RILIS: migrasi lewat session pooler 5432 (DB_DIRECT_URL) SEBELUM
// deploy kode, sesudah migration premium_orders (FEAT-PAY-001). Aman dijalankan ulang.

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payment_webhook_events') || !Schema::hasTable('premium_orders')) {
            return;
        }

        Schema::create('payment_webhook_events', function (Blueprint $t) {
            $t->id();
            $t->string('gateway', 30);
            $t->string('event_id', 100);
            $t->foreignId('order_id')->nullable()->constrained('premium_orders')->restrictOnDelete();
            $t->string('gateway_order_id', 64)->nullable();
            $t->string('gateway_status', 20);
            $t->bigInteger('amount_idr')->nullable();
            $t->string('outcome', 40);
            $t->timestamp('occurred_at')->nullable();
            $t->timestamp('received_at');
            $t->timestamps();

            $t->unique(['gateway', 'event_id']);
            $t->index('order_id');
            $t->index('received_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payment_webhook_events ADD CONSTRAINT ck_payment_webhook_events_status CHECK (gateway_status IN ('paid','failed','expired','pending'))");
            DB::statement(
                "ALTER TABLE payment_webhook_events ADD CONSTRAINT ck_payment_webhook_events_outcome " .
                "CHECK (outcome IN ('processed','ignored','rejected_order_not_found','rejected_amount_mismatch','rejected_inquiry_mismatch'))"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
    }
};
