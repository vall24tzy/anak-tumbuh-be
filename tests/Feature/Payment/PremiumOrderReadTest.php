<?php

namespace Tests\Feature\Payment;

use App\Models\PremiumOrder;
use App\Services\Payment\FakeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PaymentTestHelpers;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PAY-001 (Contract Payment 4.2, 4.3, bagian 6; C-3). GET /premium/orders dan GET /premium/orders/{id},
// termasuk kedaluwarsa malas dan verifikasi ke penyedia saat webhook tertunda.
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP; jalankan php artisan test lalu laporkan hasilnya.

class PremiumOrderReadTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers, PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->payConfig();
    }

    // ---------------------------------------------------------------- GET /premium/orders

    /** @test */
    public function akses_student_dan_super_admin_boleh_headmaster_teacher_403_tanpa_token_401(): void
    {
        $w = $this->world();

        $this->api('GET', '/api/v1/premium/orders', $w['studentUser'])->assertOk();
        $this->api('GET', '/api/v1/premium/orders', $w['sa'])->assertOk();
        $this->api('GET', '/api/v1/premium/orders', $w['hm'])->assertStatus(403);
        $this->api('GET', '/api/v1/premium/orders', $w['teacher'])->assertStatus(403);
        $this->api('GET', '/api/v1/premium/orders')->assertStatus(401);
    }

    /** @test */
    public function student_hanya_melihat_pesanan_sendiri_super_admin_melihat_semua_dengan_bentuk_berbeda(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        $other = $this->fxStudent($w['school'], '3002');
        $mine = $this->makeOrder($w['student'], $plan);
        $theirs = $this->makeOrder($other->student, $plan);

        $student = $this->api('GET', '/api/v1/premium/orders', $w['studentUser'])->assertOk();
        $this->assertSame([$mine->id], array_column($student->json('data'), 'id'));
        foreach (['gateway', 'gateway_order_id', 'gateway_reference', 'student', 'activated_from'] as $key) {
            $this->assertArrayNotHasKey($key, $student->json('data.0'));
        }

        $admin = $this->api('GET', '/api/v1/premium/orders', $w['sa'])->assertOk();
        $this->assertSame([$theirs->id, $mine->id], array_column($admin->json('data'), 'id')); // created_at DESC, id DESC
        $this->assertSame('fake', $admin->json('data.0.gateway'));
        $this->assertSame('SD Premium', $admin->json('data.1.student.school.name'));
        $this->assertSame('3001', $admin->json('data.1.student.nisn'));
        $this->assertArrayHasKey('activated_from', $admin->json('data.0'));
    }

    /** @test */
    public function paginasi_dan_meta(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        $ids = [];
        foreach (['3002', '3003', '3004'] as $nisn) {
            $ids[] = $this->makeOrder($this->fxStudent($w['school'], $nisn)->student, $plan)->id;
        }

        $res = $this->api('GET', '/api/v1/premium/orders?per_page=2&page=1', $w['sa'])->assertOk();
        $this->assertCount(2, $res->json('data'));
        $this->assertSame(['page' => 1, 'per_page' => 2, 'total' => 3, 'total_pages' => 2], $res->json('meta'));
        $this->assertSame($ids[2], $res->json('data.0.id'));

        $this->api('GET', '/api/v1/premium/orders?per_page=101', $w['sa'])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->api('GET', '/api/v1/premium/orders?page=0', $w['sa'])->assertStatus(422);
        $this->api('GET', '/api/v1/premium/orders?page=99', $w['sa'])->assertOk()->assertJsonPath('data', []);
    }

    /** @test */
    public function filter_status_dan_filter_khusus_super_admin(): void
    {
        $w = $this->world();
        $monthly = $this->plan('monthly', 30, 15000);
        $yearly = $this->plan('yearly', 365, 150000);
        $otherSchool = $this->fxSchool('SD Lain');
        $stranger = $this->fxStudent($otherSchool, '4001');

        $a = $this->makeOrder($w['student'], $monthly);
        $b = $this->makeOrder($w['student'], $yearly, 'failed');
        $c = $this->makeOrder($stranger->student, $monthly);
        DB::table('premium_orders')->where('id', $a->id)->update(['created_at' => '2026-12-01 10:00:00']);
        DB::table('premium_orders')->where('id', $b->id)->update(['created_at' => '2026-12-02 23:59:59']);

        $ids = fn (string $qs) => array_column($this->api('GET', "/api/v1/premium/orders?{$qs}", $w['sa'])->assertOk()->json('data'), 'id');

        $this->assertEqualsCanonicalizing([$a->id, $c->id], $ids('status=pending'));
        $this->assertSame([$b->id], $ids('status=failed'));
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $ids("student_id={$w['student']->id}"));
        $this->assertSame([$c->id], $ids("school_id={$otherSchool->id}"));
        $this->assertEqualsCanonicalizing([$b->id], $ids("plan_id={$yearly->id}"));
        $this->assertSame([$a->id], $ids('created_from=2026-12-01&created_to=2026-12-01')); // batas atas hari itu inklusif
        $this->assertEqualsCanonicalizing([$b->id], $ids('created_from=2026-12-02&created_to=2026-12-02'));
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $ids('created_from=2026-12-01&created_to=2026-12-02'));

        $this->api('GET', '/api/v1/premium/orders?status=lunas', $w['sa'])->assertStatus(422);
        $this->api('GET', '/api/v1/premium/orders?created_from=01-12-2026', $w['sa'])->assertStatus(422);
    }

    /** @test */
    public function filter_khusus_super_admin_ditolak_422_untuk_student(): void
    {
        $w = $this->world();

        foreach (['student_id=1', 'school_id=1', 'plan_id=1', 'created_from=2026-12-01', 'created_to=2026-12-01'] as $qs) {
            $this->api('GET', "/api/v1/premium/orders?{$qs}", $w['studentUser'])
                ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        }

        $this->api('GET', '/api/v1/premium/orders?status=pending', $w['studentUser'])->assertOk(); // status berlaku untuk keduanya
    }

    // ---------------------------------------------------------------- kedaluwarsa malas (bagian 6)

    /** @test */
    public function pending_yang_lewat_expires_at_ditampilkan_dan_disimpan_expired_saat_daftar_dibaca(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        $order = $this->makeOrder($w['student'], $plan, 'pending', '2026-12-10 02:59:59'); // sudah lewat dari T

        $res = $this->api('GET', '/api/v1/premium/orders?status=expired', $w['studentUser'])->assertOk();

        $this->assertSame([$order->id], array_column($res->json('data'), 'id'));
        $this->assertSame('expired', $res->json('data.0.status'));
        $this->assertNull($res->json('data.0.payment_url'));
        $this->assertSame('expired', $this->orderRow($order->id)->status);
    }

    /** @test */
    public function kedaluwarsa_tepat_pada_expires_at_dan_super_admin_menandai_seluruh_tabel(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        $other = $this->fxStudent($w['school'], '3002');
        $exact = $this->makeOrder($w['student'], $plan, 'pending', '2026-12-10 03:00:00');      // == T -> expired
        $later = $this->makeOrder($other->student, $plan, 'pending', '2026-12-10 03:00:01');    // T+1 detik -> pending

        $this->api('GET', '/api/v1/premium/orders', $w['sa'])->assertOk();

        $this->assertSame('expired', $this->orderRow($exact->id)->status);
        $this->assertSame('pending', $this->orderRow($later->id)->status);
    }

    // ---------------------------------------------------------------- GET /premium/orders/{id}

    /** @test */
    public function show_student_milik_sendiri_200_milik_orang_lain_404_super_admin_semua_id_tidak_ada_404(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        $other = $this->fxStudent($w['school'], '3002');
        $mine = $this->makeOrder($w['student'], $plan);
        $theirs = $this->makeOrder($other->student, $plan);

        $this->api('GET', "/api/v1/premium/orders/{$mine->id}", $w['studentUser'])->assertOk()->assertJsonPath('data.id', $mine->id);
        $this->api('GET', "/api/v1/premium/orders/{$theirs->id}", $w['studentUser'])->assertStatus(404);
        $this->api('GET', "/api/v1/premium/orders/{$theirs->id}", $w['sa'])->assertOk()->assertJsonPath('data.student.nisn', '3002');
        $this->api('GET', '/api/v1/premium/orders/999999', $w['sa'])->assertStatus(404);
        $this->api('GET', "/api/v1/premium/orders/{$mine->id}", $w['hm'])->assertStatus(403);
        $this->api('GET', "/api/v1/premium/orders/{$mine->id}")->assertStatus(401);
    }

    /** @test */
    public function payment_url_hanya_terisi_saat_pending(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        $order = $this->makeOrder($w['student'], $plan);
        DB::table('premium_orders')->where('id', $order->id)->update(['payment_url' => 'https://fake-pay.test/checkout/x']);

        $this->api('GET', "/api/v1/premium/orders/{$order->id}", $w['studentUser'])->assertJsonPath('data.payment_url', 'https://fake-pay.test/checkout/x');

        DB::table('premium_orders')->where('id', $order->id)->update([
            'status' => 'paid', 'paid_at' => '2026-12-10 03:00:00', 'activated_from' => '2026-12-10 03:00:00', 'activated_until' => '2027-01-09 03:00:00',
        ]);

        $this->api('GET', "/api/v1/premium/orders/{$order->id}", $w['studentUser'])
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.payment_url', null)
            ->assertJsonPath('data.activated_until', '2027-01-09T03:00:00Z');
    }

    // ---------------------------------------------------------------- verifikasi saat webhook tertunda (4.3)

    private function pendingOrderViaApi(array $w, $plan): array
    {
        $id = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201)->json('data.id');

        return [$id, PremiumOrder::find($id)->gateway_order_id];
    }

    /** @test */
    public function verifikasi_tidak_dijalankan_sebelum_60_detik(): void
    {
        $w = $this->world();
        [$id, $gwId] = $this->pendingOrderViaApi($w, $this->plan());
        FakeGateway::setStatus($gwId, 'paid', 15000);

        $this->travelTo($this->t()->addSeconds(59));
        $this->api('GET', "/api/v1/premium/orders/{$id}", $w['studentUser'])->assertOk()->assertJsonPath('data.status', 'pending');

        $this->assertNull($this->rawUntil('students', $w['student']->id));
        $this->assertNull($this->orderRow($id)->gateway_checked_at);
    }

    /** @test */
    public function penyedia_menyatakan_paid_mengaktifkan_premium_sekali_saja(): void
    {
        $w = $this->world();
        [$id, $gwId] = $this->pendingOrderViaApi($w, $this->plan('monthly', 30, 15000));
        FakeGateway::setStatus($gwId, 'paid', 15000);

        $now = $this->t()->addSeconds(61);
        $this->travelTo($now);

        $res = $this->api('GET', "/api/v1/premium/orders/{$id}", $w['studentUser'])->assertOk();
        $until = $now->addDays(30);

        $res->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.payment_url', null)
            ->assertJsonPath('data.paid_at', $now->toIso8601ZuluString())
            ->assertJsonPath('data.activated_until', $until->toIso8601ZuluString());
        $this->assertSame($until->format('Y-m-d H:i:s'), $this->rawUntil('students', $w['student']->id));

        // Pembacaan berikutnya tidak memperpanjang lagi.
        $this->travelTo($now->addMinutes(5));
        $this->api('GET', "/api/v1/premium/orders/{$id}", $w['studentUser'])->assertOk()->assertJsonPath('data.status', 'paid');
        $this->assertSame($until->format('Y-m-d H:i:s'), $this->rawUntil('students', $w['student']->id));
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'premium_order_paid')->count());
    }

    /** @test */
    public function nominal_inquiry_berbeda_tidak_mengaktifkan_pesanan(): void
    {
        $w = $this->world();
        [$id, $gwId] = $this->pendingOrderViaApi($w, $this->plan('monthly', 30, 15000));
        FakeGateway::setStatus($gwId, 'paid', 1);

        $this->travelTo($this->t()->addSeconds(61));
        $this->api('GET', "/api/v1/premium/orders/{$id}", $w['studentUser'])->assertOk()->assertJsonPath('data.status', 'pending');

        $this->assertNull($this->rawUntil('students', $w['student']->id));
    }

    /** @test */
    public function inquiry_gagal_mengembalikan_status_tersimpan_tanpa_galat_dan_checked_at_tetap_diisi(): void
    {
        $w = $this->world();
        [$id] = $this->pendingOrderViaApi($w, $this->plan());
        FakeGateway::failInquiry();

        $at = $this->t()->addSeconds(61);
        $this->travelTo($at);
        $this->api('GET', "/api/v1/premium/orders/{$id}", $w['studentUser'])->assertOk()->assertJsonPath('data.status', 'pending');

        $checked = $this->orderRow($id)->gateway_checked_at;
        $this->assertSame($at->format('Y-m-d H:i:s'), $checked); // C-3a

        // Dalam 30 detik berikutnya tidak diperiksa lagi (nilai tidak berubah).
        $this->travelTo($at->addSeconds(10));
        $this->api('GET', "/api/v1/premium/orders/{$id}", $w['studentUser'])->assertOk();
        $this->assertSame($checked, $this->orderRow($id)->gateway_checked_at);

        // Sesudah 30 detik diperiksa lagi.
        $this->travelTo($at->addSeconds(31));
        $this->api('GET', "/api/v1/premium/orders/{$id}", $w['studentUser'])->assertOk();
        $this->assertSame($at->addSeconds(31)->format('Y-m-d H:i:s'), $this->orderRow($id)->gateway_checked_at);
    }

    /** @test */
    public function inquiry_failed_dan_expired_memperbarui_status_pesanan(): void
    {
        $w = $this->world();
        $monthly = $this->plan('monthly', 30, 15000);
        $yearly = $this->plan('yearly', 365, 150000);
        [$a, $gwA] = $this->pendingOrderViaApi($w, $monthly);
        [$b, $gwB] = $this->pendingOrderViaApi($w, $yearly);
        FakeGateway::setStatus($gwA, 'failed');
        FakeGateway::setStatus($gwB, 'expired');

        $this->travelTo($this->t()->addSeconds(61));
        $this->api('GET', "/api/v1/premium/orders/{$a}", $w['studentUser'])->assertOk()->assertJsonPath('data.status', 'failed');
        $this->api('GET', "/api/v1/premium/orders/{$b}", $w['studentUser'])->assertOk()->assertJsonPath('data.status', 'expired');

        $this->assertSame('gateway_failed', $this->orderRow($a)->failure_reason);
        $this->assertNull($this->rawUntil('students', $w['student']->id));
    }

    /** @test */
    public function pesanan_expired_atau_failed_tidak_diverifikasi_ulang_batas_yang_diterima(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        [$id, $gwId] = $this->pendingOrderViaApi($w, $plan);
        FakeGateway::setStatus($gwId, 'paid', 15000);

        $this->travelTo($this->t()->addHours(25)); // lewat expires_at
        $this->api('GET', "/api/v1/premium/orders/{$id}", $w['studentUser'])->assertOk()->assertJsonPath('data.status', 'expired');

        $this->assertNull($this->rawUntil('students', $w['student']->id)); // C-3b: pemulihannya lewat webhook atau manual
    }

    /** @test */
    public function gateway_tidak_aktif_saat_baca_tetap_200_dengan_status_tersimpan(): void
    {
        $w = $this->world();
        [$id] = $this->pendingOrderViaApi($w, $this->plan());
        $this->payConfig(false);

        $this->travelTo($this->t()->addSeconds(61));
        $this->api('GET', "/api/v1/premium/orders/{$id}", $w['studentUser'])->assertOk()->assertJsonPath('data.status', 'pending');
    }
}
