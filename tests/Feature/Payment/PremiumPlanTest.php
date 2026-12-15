<?php

namespace Tests\Feature\Payment;

use App\Models\AuditLog;
use App\Models\PremiumPlan;
use Database\Seeders\PremiumPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PaymentTestHelpers;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PAY-001 (Contract Payment bagian 3; Matrix #78, #79; keputusan Pemilik 10 Des 2026: harga dan durasi dapat
// diubah Super Admin, berlaku untuk pesanan baru).
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP; jalankan php artisan test lalu laporkan hasilnya.

class PremiumPlanTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers, PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->payConfig();
    }

    private function body(array $over = []): array
    {
        return $over + ['code' => 'weekly', 'name' => 'Premium Mingguan', 'duration_days' => 7, 'price_idr' => 5000];
    }

    /** @test */
    public function akses_get_student_dan_super_admin_boleh_headmaster_teacher_403_tanpa_token_401(): void
    {
        $w = $this->world();

        $this->api('GET', '/api/v1/premium/plans', $w['studentUser'])->assertOk();
        $this->api('GET', '/api/v1/premium/plans', $w['sa'])->assertOk();
        $this->api('GET', '/api/v1/premium/plans', $w['hm'])->assertStatus(403);
        $this->api('GET', '/api/v1/premium/plans', $w['teacher'])->assertStatus(403);
        $this->api('GET', '/api/v1/premium/plans')->assertStatus(401);
    }

    /** @test */
    public function tulis_hanya_super_admin(): void
    {
        $w = $this->world();
        $plan = $this->plan();

        foreach (['studentUser', 'hm', 'teacher'] as $who) {
            $this->api('POST', '/api/v1/premium/plans', $w[$who], $this->body())->assertStatus(403);
            $this->api('PATCH', "/api/v1/premium/plans/{$plan->id}", $w[$who], ['price_idr' => 1])->assertStatus(403);
        }

        $this->api('POST', '/api/v1/premium/plans', null, $this->body())->assertStatus(401);
        $this->assertSame(1, PremiumPlan::count());
    }

    /** @test */
    public function student_hanya_melihat_paket_aktif_super_admin_semua_urut_durasi_lalu_id(): void
    {
        $w = $this->world();
        $this->plan('yearly', 365, 150000);
        $this->plan('monthly', 30, 15000);
        $this->plan('lama', 7, 5000, false);

        $student = $this->api('GET', '/api/v1/premium/plans', $w['studentUser'])->assertOk();
        $this->assertSame(['monthly', 'yearly'], array_column($student->json('data'), 'code'));

        $admin = $this->api('GET', '/api/v1/premium/plans', $w['sa'])->assertOk();
        $this->assertSame(['lama', 'monthly', 'yearly'], array_column($admin->json('data'), 'code'));
        $this->assertSame(['id', 'code', 'name', 'duration_days', 'price_idr', 'is_active'], array_keys($admin->json('data.0')));
        $this->assertArrayNotHasKey('meta', $admin->json());
    }

    /** @test */
    public function super_admin_membuat_paket_201_bawaan_aktif_dan_tercatat_di_audit(): void
    {
        $w = $this->world();

        $res = $this->api('POST', '/api/v1/premium/plans', $w['sa'], $this->body())->assertStatus(201);
        $res->assertJsonPath('data.code', 'weekly')->assertJsonPath('data.is_active', true)->assertJsonPath('data.price_idr', 5000);

        $log = AuditLog::where('action', 'premium_plan_create')->get();
        $this->assertCount(1, $log);
        $this->assertSame('premium_plan', $log[0]->entity_type);
        $this->assertSame($res->json('data.id'), (int) $log[0]->entity_id);
        $this->assertSame($w['sa']->id, (int) $log[0]->actor_user_id);
    }

    /** @test */
    public function validasi_pembuatan_paket(): void
    {
        $w = $this->world();
        $this->plan('weekly', 7, 5000);

        $bad = [
            'kode ganda'        => $this->body(),
            'kode huruf besar'  => $this->body(['code' => 'Weekly2']),
            'kode terlalu pendek' => $this->body(['code' => 'a']),
            'kode > 30'         => $this->body(['code' => str_repeat('a', 31)]),
            'durasi 0'          => $this->body(['code' => 'a1', 'duration_days' => 0]),
            'durasi 3651'       => $this->body(['code' => 'a2', 'duration_days' => 3651]),
            'harga 0'           => $this->body(['code' => 'a3', 'price_idr' => 0]),
            'harga pecahan'     => $this->body(['code' => 'a4', 'price_idr' => 1500.5]),
            'nama kosong'       => $this->body(['code' => 'a5', 'name' => '']),
            'nama > 100'        => $this->body(['code' => 'a6', 'name' => str_repeat('x', 101)]),
            'is_active bukan boolean' => $this->body(['code' => 'a7', 'is_active' => 'mungkin']),
        ];

        foreach ($bad as $label => $body) {
            $this->api('POST', '/api/v1/premium/plans', $w['sa'], $body)
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'validation_failed');
        }

        // Harga minimum 1 diterima (batas penyedia diperiksa saat membuat transaksi, bukan di sini).
        $this->api('POST', '/api/v1/premium/plans', $w['sa'], $this->body(['code' => 'murah', 'price_idr' => 1]))->assertStatus(201);
    }

    /** @test */
    public function super_admin_mengubah_harga_durasi_nama_dan_status_aktif(): void
    {
        $w = $this->world();
        $plan = $this->plan('monthly', 30, 15000);

        $this->api('PATCH', "/api/v1/premium/plans/{$plan->id}", $w['sa'], ['price_idr' => 20000])
            ->assertOk()->assertJsonPath('data.price_idr', 20000)->assertJsonPath('data.duration_days', 30);

        $this->api('PATCH', "/api/v1/premium/plans/{$plan->id}", $w['sa'], ['duration_days' => 31, 'name' => 'Baru', 'is_active' => false])
            ->assertOk()->assertJsonPath('data.duration_days', 31)->assertJsonPath('data.name', 'Baru')->assertJsonPath('data.is_active', false);

        $this->assertSame(2, AuditLog::where('action', 'premium_plan_update')->count());
        $this->assertSame('premium_plan', AuditLog::where('action', 'premium_plan_update')->first()->entity_type);
    }

    /** @test */
    public function patch_tanpa_perubahan_nilai_tidak_menulis_audit(): void
    {
        $w = $this->world();
        $plan = $this->plan('monthly', 30, 15000);

        $this->api('PATCH', "/api/v1/premium/plans/{$plan->id}", $w['sa'], ['price_idr' => 15000, 'is_active' => true])->assertOk();

        $this->assertSame(0, AuditLog::where('action', 'premium_plan_update')->count());
    }

    /** @test */
    public function field_di_luar_allowlist_ditolak_protected_field_dan_seluruh_request_gagal(): void
    {
        $w = $this->world();
        $plan = $this->plan('monthly', 30, 15000);

        foreach (['code', 'id', 'created_at'] as $field) {
            $res = $this->api('PATCH', "/api/v1/premium/plans/{$plan->id}", $w['sa'], ['price_idr' => 1, $field => 'x'])
                ->assertStatus(422)->assertJsonPath('error.code', 'protected_field');
            $this->assertSame($field, $res->json('error.details.0.field'));
        }

        $this->assertSame(15000, (int) PremiumPlan::find($plan->id)->price_idr); // tidak ada perubahan parsial
    }

    /** @test */
    public function patch_tanpa_field_allowlist_422_id_tidak_ada_404_nilai_tidak_valid_422(): void
    {
        $w = $this->world();
        $plan = $this->plan();

        $this->api('PATCH', "/api/v1/premium/plans/{$plan->id}", $w['sa'], [])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->api('PATCH', '/api/v1/premium/plans/999999', $w['sa'], ['price_idr' => 1])->assertStatus(404);
        $this->api('PATCH', "/api/v1/premium/plans/{$plan->id}", $w['sa'], ['price_idr' => 0])->assertStatus(422);
        $this->api('PATCH', "/api/v1/premium/plans/{$plan->id}", $w['sa'], ['duration_days' => 3651])->assertStatus(422);
    }

    /** @test */
    public function tidak_ada_delete_paket(): void
    {
        $w = $this->world();
        $plan = $this->plan();

        $this->api('DELETE', "/api/v1/premium/plans/{$plan->id}", $w['sa'])->assertStatus(405);
        $this->assertNotNull(PremiumPlan::find($plan->id));
    }

    /** @test */
    public function seeder_membuat_dua_paket_awal_dan_tidak_menimpa_harga_yang_sudah_diubah(): void
    {
        $w = $this->world();

        $this->seed(PremiumPlanSeeder::class);

        $monthly = PremiumPlan::where('code', 'monthly')->first();
        $yearly = PremiumPlan::where('code', 'yearly')->first();
        $this->assertSame([30, 15000, true], [$monthly->duration_days, $monthly->price_idr, $monthly->is_active]);
        $this->assertSame([365, 150000, true], [$yearly->duration_days, $yearly->price_idr, $yearly->is_active]);

        $this->api('PATCH', "/api/v1/premium/plans/{$monthly->id}", $w['sa'], ['price_idr' => 20000, 'is_active' => false])->assertOk();

        $this->seed(PremiumPlanSeeder::class); // dijalankan ulang

        $this->assertSame(2, PremiumPlan::count());
        $monthly->refresh();
        $this->assertSame(20000, $monthly->price_idr);
        $this->assertFalse($monthly->is_active);
    }
}
