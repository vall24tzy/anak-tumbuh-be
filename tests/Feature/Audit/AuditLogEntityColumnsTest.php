<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Services\User\AuditLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesSchoolFixtures;
use Tests\TestCase;

// FEAT-AUDIT-001 (K-3, keputusan Pemilik 2 Des 2026; DB-Design-v1.5-Errata-FEAT §4): audit_logs mendapat
// entity_type dan entity_id (nullable) agar perubahan rombel/sekolah tertelusur per entitas.
// Pola test skema mengikuti F-31 (AuditLogNullableTargetTest).
//
// STATUS EKSEKUSI: ditulis di sandbox tanpa PHP/PostgreSQL; belum dijalankan. Jalankan `php artisan test`.

class AuditLogEntityColumnsTest extends TestCase
{
    use RefreshDatabase, CreatesSchoolFixtures;

    private const MIGRATION = 'migrations/2026_12_02_100000_add_entity_columns_to_audit_logs_table.php';

    /** @test */
    public function skema_kolom_entity_ada_bertipe_benar_dan_nullable(): void
    {
        $rows = collect(DB::select(
            "SELECT column_name, data_type, character_maximum_length, is_nullable FROM information_schema.columns
             WHERE table_name = 'audit_logs' AND column_name IN ('entity_type', 'entity_id')"
        ))->keyBy('column_name');

        $this->assertCount(2, $rows);
        $this->assertSame('character varying', $rows['entity_type']->data_type);
        $this->assertSame(30, (int) $rows['entity_type']->character_maximum_length);
        $this->assertSame('YES', $rows['entity_type']->is_nullable);
        $this->assertSame('bigint', $rows['entity_id']->data_type);
        $this->assertSame('YES', $rows['entity_id']->is_nullable);
    }

    /** @test */
    public function ada_indeks_entity_type_entity_id(): void
    {
        $defs = collect(DB::select("SELECT indexdef FROM pg_indexes WHERE tablename = 'audit_logs'"))
            ->pluck('indexdef');

        $this->assertTrue(
            $defs->contains(fn ($d) => str_contains($d, '(entity_type, entity_id)')),
            'indeks (entity_type, entity_id) tidak ditemukan'
        );
    }

    /** @test */
    public function fillable_memuat_kedua_kolom(): void
    {
        $fillable = (new AuditLog())->getFillable();

        $this->assertContains('entity_type', $fillable);
        $this->assertContains('entity_id', $fillable);
    }

    /** @test */
    public function pemanggil_lama_tanpa_entity_menyimpan_null_pada_kedua_kolom(): void
    {
        $actor  = $this->fxSuperAdmin();
        $target = $this->fxTeacher($this->fxSchool(), '2001');
        $svc    = app(AuditLogService::class);

        $svc->record($actor, 'event_dua_argumen');
        $svc->record($actor, 'password_reset', $target);

        $a = AuditLog::where('action', 'event_dua_argumen')->first();
        $b = AuditLog::where('action', 'password_reset')->first();

        $this->assertNotNull($a);
        $this->assertNull($a->entity_type);
        $this->assertNull($a->entity_id);
        $this->assertSame($target->id, $b->target_user_id);
        $this->assertNull($b->entity_type);
        $this->assertNull($b->entity_id);
    }

    /** @test */
    public function record_dengan_entity_tanpa_target_menyimpan_identitas_entitas(): void
    {
        $actor = $this->fxSuperAdmin();

        app(AuditLogService::class)->record($actor, 'rombel_premium_update', null, AuditLog::ENTITY_ROMBEL, 12);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id'  => $actor->id,
            'action'         => 'rombel_premium_update',
            'target_user_id' => null,
            'entity_type'    => 'rombel',
            'entity_id'      => 12,
        ]);
    }

    /** @test */
    public function record_dengan_target_dan_entity_menyimpan_keduanya(): void
    {
        $actor  = $this->fxSuperAdmin();
        $target = $this->fxTeacher($this->fxSchool(), '2002');

        app(AuditLogService::class)->record($actor, 'student_premium_update', $target, AuditLog::ENTITY_STUDENT, 55);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id'  => $actor->id,
            'action'         => 'student_premium_update',
            'target_user_id' => $target->id,
            'entity_type'    => 'student',
            'entity_id'      => 55,
        ]);
    }

    /** @test */
    public function record_tidak_melempar_bila_penulisan_gagal(): void
    {
        $actor = $this->fxSuperAdmin();
        Log::spy();

        // 31 karakter melanggar varchar(30): INSERT gagal. record() harus menelan galatnya (non-blocking).
        app(AuditLogService::class)->record($actor, 'event_gagal', null, str_repeat('x', 31), 1);

        Log::shouldHaveReceived('warning')->once();

        // JANGAN menjalankan query setelah ini: di dalam RefreshDatabase (satu transaksi PostgreSQL) INSERT yang
        // gagal membuat transaksi berstatus aborted. Itulah alasan audit kartu QR sekelas ditulis SETELAH commit
        // (FEAT-DOC-001 butir 7.1).
    }

    /** @test */
    public function migration_down_lalu_up_dan_up_ulang_aman(): void
    {
        $migration = require database_path(self::MIGRATION);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('audit_logs', 'entity_type'));
        $this->assertFalse(Schema::hasColumn('audit_logs', 'entity_id'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('audit_logs', 'entity_type'));
        $this->assertTrue(Schema::hasColumn('audit_logs', 'entity_id'));

        $migration->up(); // idempoten: kolom sudah ada, tidak melempar
        $this->assertTrue(Schema::hasColumn('audit_logs', 'entity_id'));
    }
}
