<?php

namespace Tests\Feature\Payment;

use App\Models\AuditLog;
use App\Models\PremiumOrder;
use App\Models\PremiumPlan;
use App\Services\Payment\FakeGateway;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PaymentTestHelpers;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PAY-001 (Contract Payment 4.1, 10, 13; KP-2, KP-5, KP-6, T-2b, T-3, N-2). POST /premium/orders.
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP; jalankan php artisan test lalu laporkan hasilnya.
// Permintaan yang benar-benar serentak tidak dapat dibuktikan di dalam RefreshDatabase (satu koneksi): lihat catatan
// di docs/team-log/FEAT-PAY-001.md (indeks unik dibuktikan langsung, balapan diuji manual).

class PremiumOrderCreateTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers, PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->payConfig();
    }

    // ---------------------------------------------------------------- akses

    /** @test */
    public function hanya_student_role_lain_403_tanpa_token_401(): void
    {
        $w = $this->world();
        $plan = $this->plan();

        foreach (['sa', 'hm', 'teacher'] as $who) {
            $this->postOrder($w[$who], $plan->id)->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
        }

        $this->api('POST', '/api/v1/premium/orders', null, ['plan_id' => $plan->id])->assertStatus(401);
        $this->assertSame(0, PremiumOrder::count());
    }

    // ---------------------------------------------------------------- pembuatan

    /** @test */
    public function membuat_pesanan_201_dengan_salinan_paket_dan_url_bayar(): void
    {
        $w = $this->world();
        $plan = $this->plan('monthly', 30, 15000);

        $res = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201);

        $res->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.amount_idr', 15000)
            ->assertJsonPath('data.duration_days', 30)
            ->assertJsonPath('data.plan.code', 'monthly')
            ->assertJsonPath('data.created_at', '2026-12-10T03:00:00Z')
            ->assertJsonPath('data.expires_at', '2026-12-11T03:00:00Z') // KP-2: T + 24 jam
            ->assertJsonPath('data.paid_at', null)
            ->assertJsonPath('data.activated_until', null);
        $this->assertStringStartsWith('https://fake-pay.test/checkout/', $res->json('data.payment_url'));

        // Bentuk Student: tanpa rujukan penyedia dan tanpa data siswa.
        foreach (['gateway', 'gateway_order_id', 'gateway_reference', 'student', 'activated_from'] as $key) {
            $res->assertJsonMissingPath("data.{$key}");
        }

        $row = $this->orderRow($res->json('data.id'));
        $this->assertSame($w['student']->id, (int) $row->student_id);
        $this->assertSame('fake', $row->gateway);
        $this->assertMatchesRegularExpression('/^ATP-' . $row->id . '-[a-z0-9]{8}$/', $row->gateway_order_id);
        $this->assertNotNull($row->gateway_reference);
        $this->assertSame(1, FakeGateway::transactionCount());
    }

    /** @test */
    public function field_selain_plan_id_ditolak_field_not_accepted_tanpa_efek(): void
    {
        $w = $this->world();
        $plan = $this->plan();

        foreach (['amount', 'price', 'price_idr', 'duration_days', 'student_id', 'apa_saja'] as $field) {
            $res = $this->postOrder($w['studentUser'], $plan->id, [$field => 1])
                ->assertStatus(422)->assertJsonPath('error.code', 'field_not_accepted');
            $this->assertSame($field, $res->json('error.details.0.field'));
        }

        $this->assertSame(0, PremiumOrder::count());
        $this->assertSame(0, FakeGateway::createCalls());
    }

    /** @test */
    public function plan_id_tidak_ada_422_validation_failed_dan_paket_nonaktif_422_plan_not_available(): void
    {
        $w = $this->world();
        $off = $this->plan('lama', 7, 5000, false);

        $this->postOrder($w['studentUser'], 999999)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->api('POST', '/api/v1/premium/orders', $w['studentUser'], [])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->postOrder($w['studentUser'], $off->id)->assertStatus(422)->assertJsonPath('error.code', 'plan_not_available');

        $this->assertSame(0, PremiumOrder::count());
    }

    // ---------------------------------------------------------------- KP-5: satu pending per (siswa, paket)

    /** @test */
    public function pesanan_pending_yang_sama_dikembalikan_200_tanpa_pesanan_atau_transaksi_kedua(): void
    {
        $w = $this->world();
        $plan = $this->plan();

        $first = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201);
        $second = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(200);

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame($first->json('data.payment_url'), $second->json('data.payment_url'));
        $this->assertSame(1, PremiumOrder::count());
        $this->assertSame(1, FakeGateway::transactionCount());
        $this->assertSame(1, FakeGateway::createCalls()); // payment_url sudah terisi: tidak ada panggilan kedua
    }

    /** @test */
    public function paket_berbeda_atau_siswa_berbeda_membuat_pesanan_sendiri(): void
    {
        $w = $this->world();
        $monthly = $this->plan('monthly', 30, 15000);
        $yearly = $this->plan('yearly', 365, 150000);
        $other = $this->fxStudent($w['school'], '3002');

        $a = $this->postOrder($w['studentUser'], $monthly->id)->assertStatus(201);
        $b = $this->postOrder($w['studentUser'], $yearly->id)->assertStatus(201);
        $c = $this->postOrder($other, $monthly->id)->assertStatus(201);

        $this->assertCount(3, array_unique([$a->json('data.id'), $b->json('data.id'), $c->json('data.id')]));
        $this->assertSame(150000, $b->json('data.amount_idr'));
    }

    /** @test */
    public function indeks_unik_menolak_pesanan_pending_kedua_dan_mengizinkan_non_pending(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        $this->makeOrder($w['student'], $plan, 'pending');

        // Non-pending untuk (siswa, paket) yang sama boleh banyak.
        $this->makeOrder($w['student'], $plan, 'expired');
        $this->makeOrder($w['student'], $plan, 'failed');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->makeOrder($w['student'], $plan, 'pending');
    }

    /** @test */
    public function pesanan_pending_lewat_expires_at_ditandai_expired_dan_pesanan_baru_dibuat(): void
    {
        $w = $this->world();
        $plan = $this->plan();

        $old = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201)->json('data.id');

        $this->travelTo($this->t()->addHours(25));

        $new = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201)->json('data.id');

        $this->assertNotSame($old, $new);
        $this->assertSame('expired', $this->orderRow($old)->status);
        $this->assertSame('pending', $this->orderRow($new)->status);
    }

    // ---------------------------------------------------------------- harga bukan dari klien dan snapshot

    /** @test */
    public function perubahan_harga_paket_tidak_mengubah_pesanan_lama_dan_berlaku_untuk_pesanan_baru(): void
    {
        $w = $this->world();
        $plan = $this->plan('monthly', 30, 15000);
        $other = $this->fxStudent($w['school'], '3002');

        $old = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201)->json('data.id');

        $this->api('PATCH', "/api/v1/premium/plans/{$plan->id}", $w['sa'], ['price_idr' => 20000, 'duration_days' => 31])->assertOk();

        $this->api('GET', "/api/v1/premium/orders/{$old}", $w['studentUser'])
            ->assertOk()->assertJsonPath('data.amount_idr', 15000)->assertJsonPath('data.duration_days', 30);

        $this->postOrder($other, $plan->id)->assertStatus(201)
            ->assertJsonPath('data.amount_idr', 20000)->assertJsonPath('data.duration_days', 31);
    }

    /** @test */
    public function siswa_yang_sudah_premium_lewat_sekolah_boleh_membeli(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        $this->setUntil('schools', $w['school']->id, $this->t()->addYear());

        $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201); // KP-6
    }

    // ---------------------------------------------------------------- penjaga FakeGateway (T-2b)

    /** @test */
    public function fake_tanpa_flag_aktif_atau_tanpa_rahasia_503_fake_disabled_tanpa_efek(): void
    {
        $w = $this->world();
        $plan = $this->plan();

        foreach ([[false, 'test-secret'], [true, ''], [false, '']] as [$enabled, $secret]) {
            $this->payConfig($enabled, $secret);

            $res = $this->postOrder($w['studentUser'], $plan->id)
                ->assertStatus(503)->assertJsonPath('error.code', 'payment_gateway_error');
            $this->assertSame('fake_disabled', $res->json('error.details.0.reason'));
        }

        $this->assertSame(0, PremiumOrder::count());
        $this->assertSame(0, FakeGateway::createCalls());
    }

    /** @test */
    public function penyedia_tanpa_adapter_503_gateway_not_configured_tanpa_efek(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        config(['payment.gateway' => 'belum-ada']);

        $res = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(503);
        $this->assertSame('gateway_not_configured', $res->json('error.details.0.reason'));
        $this->assertSame(0, PremiumOrder::count());
    }

    // ---------------------------------------------------------------- kegagalan gateway (T-3, N-2)

    /** @test */
    public function kegagalan_sementara_502_pesanan_tetap_pending_tanpa_url_dan_dipulihkan_post_berikutnya(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        FakeGateway::failNextCreate('temporary');

        $res = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(502)->assertJsonPath('error.code', 'payment_gateway_error');
        $this->assertSame('gateway_unavailable', $res->json('error.details.0.reason'));

        $row = PremiumOrder::first();
        $this->assertSame('pending', $row->status);
        $this->assertNull($row->payment_url);
        $this->assertSame(0, FakeGateway::transactionCount());

        // POST berikutnya memulihkan pesanan yang SAMA (T-3), bukan membuat pesanan kedua.
        $ok = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(200);
        $this->assertSame($row->id, $ok->json('data.id'));
        $this->assertNotNull($ok->json('data.payment_url'));
        $this->assertSame(1, PremiumOrder::count());
        $this->assertSame(1, FakeGateway::transactionCount());
    }

    /** @test */
    public function jawaban_penyedia_hilang_setelah_transaksi_dibuat_pemulihan_memakai_transaksi_yang_sama(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        FakeGateway::failNextCreate('temporary_created');

        $this->postOrder($w['studentUser'], $plan->id)->assertStatus(502);
        $this->assertSame(1, FakeGateway::transactionCount());

        $ok = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(200);

        $this->assertNotNull($ok->json('data.payment_url'));
        $this->assertSame(1, FakeGateway::transactionCount()); // idempoten per gatewayOrderId: tidak ada transaksi kedua
        $this->assertSame(2, FakeGateway::createCalls());
        $this->assertSame(1, PremiumOrder::count());
    }

    /** @test */
    public function penolakan_permanen_422_pesanan_failed_dan_post_berikutnya_membuat_pesanan_baru(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        FakeGateway::failNextCreate('rejected');

        $res = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(422)->assertJsonPath('error.code', 'payment_gateway_error');
        $this->assertSame('gateway_rejected', $res->json('error.details.0.reason'));

        $failed = PremiumOrder::first();
        $this->assertSame('failed', $failed->status);
        $this->assertSame('gateway_rejected', $failed->failure_reason);

        $new = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201);
        $this->assertNotSame($failed->id, $new->json('data.id'));
        $this->assertSame(2, PremiumOrder::count());
    }

    // ---------------------------------------------------------------- throttle

    /** @test */
    public function throttle_10_per_menit_per_akun_ke_11_429_akun_lain_tidak_terpengaruh(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        $other = $this->fxStudent($w['school'], '3002');

        for ($i = 1; $i <= 10; $i++) {
            $this->postOrder($w['studentUser'], $plan->id)->assertSuccessful();
        }

        $this->postOrder($w['studentUser'], $plan->id)->assertStatus(429)->assertJsonPath('error.code', 'rate_limit_exceeded');
        $this->postOrder($other, $plan->id)->assertStatus(201);
    }

    /** @test */
    public function permintaan_401_dan_403_tidak_memakai_kuota_throttle(): void
    {
        $w = $this->world();
        $plan = $this->plan();

        for ($i = 1; $i <= 12; $i++) {
            $this->api('POST', '/api/v1/premium/orders', null, ['plan_id' => $plan->id])->assertStatus(401);
            $this->postOrder($w['teacher'], $plan->id)->assertStatus(403);
        }

        $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201);
    }

    // ---------------------------------------------------------------- batasan skema (PostgreSQL)

    /** @test */
    public function check_pesanan_paid_wajib_punya_paid_at_dan_activated_until(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('CHECK constraint hanya dipasang pada PostgreSQL.');
        }

        $w = $this->world();
        $plan = $this->plan();
        $order = $this->makeOrder($w['student'], $plan, 'pending');

        // Satu UPDATE lengkap (bentuk yang dipakai aktivasi) lolos.
        DB::table('premium_orders')->where('id', $order->id)->update([
            'status' => 'paid', 'paid_at' => '2026-12-10 03:00:00', 'activated_until' => '2027-01-09 03:00:00',
        ]);
        $this->assertSame('paid', $this->orderRow($order->id)->status);

        // `paid` tanpa activated_until ditolak DB (C-8b).
        $other = $this->makeOrder($w['student'], $this->plan('yearly', 365, 150000), 'pending');
        try {
            DB::transaction(fn () => DB::table('premium_orders')->where('id', $other->id)->update(['status' => 'paid', 'paid_at' => '2026-12-10 03:00:00']));
            $this->fail('CHECK ck_premium_orders_paid_complete seharusnya menolak.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('ck_premium_orders_paid_complete', $e->getMessage());
        }
    }

    /** @test */
    public function tidak_ada_data_kartu_atau_kontak_pembayar_di_tabel_pesanan(): void
    {
        $columns = DB::getSchemaBuilder()->getColumnListing('premium_orders');

        foreach ($columns as $column) {
            $this->assertDoesNotMatchRegularExpression('/card|kartu|email|phone|telepon|payer|payload|payment_method/i', $column);
        }
    }

    // ---------------------------------------------------------------- Contract 13: sisa butir PAY-001

    /** @test */
    public function pesanan_tanpa_url_yang_tidak_pulih_berakhir_expired(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        FakeGateway::failNextCreate('temporary');

        $this->postOrder($w['studentUser'], $plan->id)->assertStatus(502);
        $id = PremiumOrder::first()->id;
        $this->assertNull($this->orderRow($id)->payment_url);

        $this->travelTo($this->t()->addHours(25));

        $this->api('GET', "/api/v1/premium/orders/{$id}", $w['studentUser'])->assertOk()->assertJsonPath('data.status', 'expired');
        $this->assertSame('expired', $this->orderRow($id)->status);
    }

    /** @test */
    public function tidak_ada_rahasia_di_respons_dan_pembuatan_pesanan_tidak_diaudit(): void
    {
        $w = $this->world();
        $plan = $this->plan();

        $created = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201);
        $listed = $this->api('GET', '/api/v1/premium/orders', $w['sa'])->assertOk();

        foreach ([$created->getContent(), $listed->getContent()] as $body) {
            $this->assertStringNotContainsString('test-secret', $body);
            $this->assertStringNotContainsString('webhook_secret', $body);
        }

        $this->assertSame(0, AuditLog::whereIn('action', ['premium_order_create', 'premium_order_paid'])->count());
    }

    /** @test */
    public function premium_until_tidak_ada_di_fillable_paket_dan_pesanan(): void
    {
        $this->assertNotContains('premium_until', (new PremiumPlan())->getFillable());
        $this->assertNotContains('premium_until', (new PremiumOrder())->getFillable());
    }
}
