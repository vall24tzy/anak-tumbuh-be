<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// FEAT-AUDIT-001 (keputusan Pemilik K-3, 2 Des 2026; DB-Design-v1.5-Errata-FEAT §4): audit perubahan
// rombel dan sekolah harus mencatat IDENTITAS entitas yang diubah. audit_logs mendapat dua kolom nullable:
//   - entity_type varchar(30): 'student' | 'rombel' | 'school'
//   - entity_id   bigint     : id baris entitas itu
// plus indeks (entity_type, entity_id) untuk menelusuri riwayat satu entitas. Tanpa foreign key (referensi
// polimorfik pada tabel append-only; baris audit tetap valid walau entitasnya kelak dihapus, mis. rombel, D-19).
// Baris lama bernilai NULL; tidak ada backfill. audit_logs infrastruktur OPSIONAL (DB Design §5.16), jadi
// dilewati bila tabelnya tidak ada (pola F-31).
//
// URUTAN RILIS: migration ini harus jalan SEBELUM kode baru dideploy. AuditLogService::record() hanya
// mengecek tabelnya (Schema::hasTable), bukan kolomnya; kode baru pada tabel tanpa kolom ini gagal menulis
// secara diam-diam (peringatan di log, non-blocking) dan jejak audit hilang.

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('audit_logs')) {
            return;
        }

        if (Schema::hasColumn('audit_logs', 'entity_type') && Schema::hasColumn('audit_logs', 'entity_id')) {
            return; // sudah diterapkan (aman dijalankan ulang)
        }

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('entity_type', 30)->nullable();
            $table->bigInteger('entity_id')->nullable();
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('audit_logs')) {
            return;
        }

        if (!Schema::hasColumn('audit_logs', 'entity_type') && !Schema::hasColumn('audit_logs', 'entity_id')) {
            return;
        }

        // Rollback membuang identitas entitas yang sudah tercatat (dua kolom ini hanya berisi data FEAT).
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['entity_type', 'entity_id']);
            $table->dropColumn(['entity_type', 'entity_id']);
        });
    }
};
