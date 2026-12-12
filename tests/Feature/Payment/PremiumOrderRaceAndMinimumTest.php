<?php

namespace Tests\Feature\Payment;

use App\Models\PremiumOrder;
use App\Models\PremiumPlan;
use App\Services\Payment\FakeGateway;
use App\Services\Payment\PremiumOrderService;
use App\Services\Premium\PremiumResolver;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\Concerns\PaymentTestHelpers;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PAY-001, perbaikan N-1 dan N-2 (hasil review 12 Des 2026; keputusan pemilik 10 Des 2026).
//
// N-1: (a) jalur ULANG saat indeks unik `uq_premium_orders_one_pending_per_student_plan` bertabrakan pada INSERT, dan
//      (b) update `payment_url` yang bersyarat `status = pending`. Mutasi yang dulu selamat (jalur ulang selalu
//      melempar; syarat status dihapus) kini membuat test gagal.
// N-2 (C-7): batas minimum nominal diperiksa SAAT TRANSAKSI DIBUAT (Contract 3.2), bukan saat paket dibuat.
//
// BATAS YANG DISADARI: dua permintaan yang benar-benar serentak tidak dapat dibuktikan di dalam RefreshDatabase
// (satu koneksi, satu transaksi). Test (a) memaksa tabrakan indeks yang sama dengan baris `pending` yang sudah lewat
// `expires_at` (tidak terlihat oleh pembacaan awal, tetapi tetap tercakup indeks); uji dua sesi nyata dicatat di
// docs/addendum/FEAT-PAY-001.md.
class PremiumOrderRaceAndMinimumTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers, PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->payConfig();
        config(['payment.min_amount_idr' => 1]);
    }

    private function findOrCreatePending($student, $plan): array
    {
        $m = new ReflectionMethod(PremiumOrderService::class, 'findOrCreatePending');
        $m->setAccessible(true);

        return $m->invoke(app(PremiumOrderService::class), $student, $plan, app(FakeGateway::class), $this->t());
    }

    // ---------------------------------------------------------------- N-1 (a): jalur ulang indeks unik

    /** @test */
    public function tabrakan_indeks_unik_memicu_ulang_menandai_kedaluwarsa_dan_membuat_pesanan_baru(): void
    {
        $w = $this->world();
        $plan = $this->plan();

        // Pesanan pending lama yang SUDAH lewat expires_at: pembacaan awal tidak menganggapnya "ada" (expires_at > T),
        // tetapi indeks unik parsial (status = pending) tetap menolak INSERT pertama.
        $old = $this->makeOrder($w['student'], $plan, 'pending', PremiumResolver::toDb($this->t()->subHour()));

        [$order, $created] = $this->findOrCreatePending($w['student'], $plan);

        $this->assertTrue($created);
        $this->assertNotSame($old->id, $order->id);
        $this->assertSame('expired', $this->orderRow($old->id)->status, 'percobaan ulang menandai yang lama expired');
        $this->assertSame('pending', $this->orderRow($order->id)->status);
        $this->assertSame(2, PremiumOrder::count());
        $this->assertSame(1, PremiumOrder::where('status', 'pending')->count());
        $this->assertMatchesRegularExpression('/^ATP-' . $order->id . '-[a-z0-9]{8}$/', $order->gateway_order_id);
    }

    /** @test */
    public function pesanan_pending_yang_masih_berlaku_dikembalikan_tanpa_insert_dan_tanpa_tabrakan(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        $existing = $this->makeOrder($w['student'], $plan);

        [$order, $created] = $this->findOrCreatePending($w['student'], $plan);

        $this->assertFalse($created);
        $this->assertSame($existing->id, $order->id);
        $this->assertSame(1, PremiumOrder::count());
    }

    /** @test */
    public function permintaan_ganda_berturut_turut_satu_pesanan_satu_transaksi_dan_pesanan_kedua_200(): void
    {
        $w = $this->world();
        $plan = $this->plan();

        $a = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201);
        $b = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(200);

        $this->assertSame($a->json('data.id'), $b->json('data.id'));
        $this->assertSame($a->json('data.payment_url'), $b->json('data.payment_url'));
        $this->assertSame(1, PremiumOrder::count());
        $this->assertSame(1, FakeGateway::transactionCount());
    }

    // ---------------------------------------------------------------- N-1 (b): update payment_url bersyarat

    /** @test */
    public function update_payment_url_tidak_menimpa_pesanan_yang_sudah_berubah_status_saat_createTransaction_berjalan(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        $paidAt = PremiumResolver::toDb($this->t());
        $until = PremiumResolver::toDb($this->t()->addDays(30));

        // Penyedia (palsu) yang, selagi createTransaction berjalan, "melihat" pesanan sudah dibayar oleh webhook lain.
        $this->app->bind(FakeGateway::class, fn () => new class($paidAt, $until) extends FakeGateway {
            public function __construct(private string $paidAt, private string $until) {}

            public function createTransaction(string $gatewayOrderId, int $amountIdr, CarbonImmutable $expiresAt, string $description, ?string $returnUrl): \App\Services\Payment\GatewayTransaction
            {
                DB::table('premium_orders')->where('gateway_order_id', $gatewayOrderId)->update([
                    'status' => 'paid', 'paid_at' => $this->paidAt, 'activated_from' => $this->paidAt, 'activated_until' => $this->until,
                ]);

                return parent::createTransaction($gatewayOrderId, $amountIdr, $expiresAt, $description, $returnUrl);
            }
        });

        $res = $this->postOrder($w['studentUser'], $plan->id)->assertSuccessful();

        $row = $this->orderRow($res->json('data.id'));
        $this->assertSame('paid', $row->status, 'status paid tidak ditimpa');
        $this->assertNull($row->payment_url, 'payment_url tidak ditulis ke pesanan yang bukan pending');
        $this->assertNull($row->gateway_reference);
        $this->assertSame('paid', $res->json('data.status'));
        $this->assertNull($res->json('data.payment_url'));
    }

    // ---------------------------------------------------------------- N-2 (C-7): batas minimum saat transaksi dibuat

    /** @test */
    public function harga_di_bawah_batas_minimum_ditolak_422_pesanan_failed_dan_penyedia_tidak_dipanggil(): void
    {
        config(['payment.min_amount_idr' => 20000]);
        $w = $this->world();
        $plan = $this->plan('monthly', 30, 15000);

        $res = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(422)
            ->assertJsonPath('error.code', 'payment_gateway_error');
        $this->assertSame('gateway_rejected', $res->json('error.details.0.reason'));

        $order = PremiumOrder::first();
        $this->assertSame('failed', $order->status);
        $this->assertSame('gateway_rejected', $order->failure_reason);
        $this->assertNull($order->payment_url);
        $this->assertSame(0, FakeGateway::createCalls(), 'penyedia tidak dipanggil');
        $this->assertSame(0, FakeGateway::transactionCount());
    }

    /** @test */
    public function harga_tepat_pada_batas_dan_di_atasnya_diterima(): void
    {
        config(['payment.min_amount_idr' => 15000]);
        $w = $this->world();
        $pas = $this->plan('monthly', 30, 15000);
        $atas = $this->plan('yearly', 365, 150000);

        $this->postOrder($w['studentUser'], $pas->id)->assertStatus(201);
        $this->postOrder($w['studentUser'], $atas->id)->assertStatus(201);

        $this->assertSame(2, FakeGateway::createCalls());
        $this->assertSame(2, PremiumOrder::where('status', 'pending')->count());
    }

    /** @test */
    public function setelah_harga_paket_dinaikkan_post_berikutnya_membuat_pesanan_baru_yang_berhasil(): void
    {
        config(['payment.min_amount_idr' => 20000]);
        $w = $this->world();
        $plan = $this->plan('monthly', 30, 15000);

        $this->postOrder($w['studentUser'], $plan->id)->assertStatus(422);
        $plan->update(['price_idr' => 20000]);

        $ok = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201);

        $this->assertSame(20000, $ok->json('data.amount_idr'));
        $this->assertSame(2, PremiumOrder::count());
        $this->assertSame(['failed', 'pending'], PremiumOrder::orderBy('id')->pluck('status')->all());
    }

    /** @test */
    public function batas_minimum_tidak_diperiksa_saat_paket_dibuat_atau_diubah_contract_3_2(): void
    {
        config(['payment.min_amount_idr' => 20000]);
        $w = $this->world();

        $this->api('POST', '/api/v1/premium/plans', $w['sa'], [
            'code' => 'murah', 'name' => 'Paket Murah', 'duration_days' => 7, 'price_idr' => 5000,
        ])->assertStatus(201);

        $id = PremiumPlan::where('code', 'murah')->value('id');
        $this->api('PATCH', "/api/v1/premium/plans/{$id}", $w['sa'], ['price_idr' => 1000])->assertStatus(200);
    }

    /** @test */
    public function batas_minimum_bawaan_adalah_satu_sehingga_tidak_membatasi_apa_pun(): void
    {
        $this->assertSame(1, (int) config('payment.min_amount_idr'));

        $w = $this->world();
        $plan = $this->plan('murah', 7, 1);

        $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201);
    }
}
