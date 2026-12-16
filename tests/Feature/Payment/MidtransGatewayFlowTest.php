<?php

namespace Tests\Feature\Payment;

use App\Models\PremiumOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\PaymentTestHelpers;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PAY-004 tahap 1: alur gabungan layanan pesanan dan webhook yang SUDAH ADA (PAY-001/PAY-002) dengan MidtransGateway,
// seluruhnya memakai Http::fake. Membuktikan adapter cocok dengan layanan, BUKAN bahwa Midtrans sandbox sungguhan bekerja
// (itu AC 2 dan 3 yang dikerjakan Pemilik di BE uji).

class MidtransGatewayFlowTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers, PaymentTestHelpers;

    private const SERVER_KEY = 'SB-Mid-server-UJI-AAAA';
    private const SIGNATURE_KEY = 'SIG-UJI-BARU-BBBB';

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();

        config([
            'payment.gateway'                         => 'midtrans',
            'payment.fake.enabled'                    => false,
            'payment.fake.webhook_secret'             => null,
            'payment.midtrans.environment'            => 'sandbox',
            'payment.midtrans.server_key'             => self::SERVER_KEY,
            'payment.midtrans.signature_key'          => self::SIGNATURE_KEY,
            'payment.midtrans.signature_key_previous' => null,
            'payment.order_ttl_minutes'               => 1440,
            'payment.return_url'                      => 'https://fe.test/return',
        ]);
        Cache::flush();
    }

    private function notify(PremiumOrder $order, array $over = [], ?string $key = self::SIGNATURE_KEY)
    {
        $p = $over + [
            'transaction_status' => 'settlement', 'transaction_id' => 'txn-uji-1', 'status_code' => '200',
            'order_id' => $order->gateway_order_id, 'gross_amount' => number_format((int) $order->amount_idr, 2, '.', ''),
            'fraud_status' => 'accept', 'payment_type' => 'qris', 'currency' => 'IDR',
        ];
        $p['signature_key'] = hash('sha512', $p['order_id'] . $p['status_code'] . $p['gross_amount'] . $key);
        $raw = json_encode($p);

        return $this->call('POST', '/api/v1/webhooks/payment', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $raw);
    }

    private function statusStub(string $transactionStatus = 'settlement', string $gross = '15000.00', string $code = '200'): void
    {
        Http::fake(['api.sandbox.midtrans.com/*' => Http::response([
            'status_code' => $code, 'transaction_status' => $transactionStatus, 'fraud_status' => 'accept',
            'gross_amount' => $gross, 'transaction_id' => 'txn-uji-1',
        ], 200)]);
    }

    /** @test */
    public function buat_pesanan_mengembalikan_payment_url_milik_midtrans_dan_menyimpan_gateway_midtrans(): void
    {
        $w = $this->world();
        $plan = $this->plan('monthly', 30, 15000);
        Http::fake(['app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'tok-1', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/tok-1',
        ], 201)]);

        $res = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(201);

        $this->assertSame('https://app.sandbox.midtrans.com/snap/v2/vtweb/tok-1', $res->json('data.payment_url'));
        $row = DB::table('premium_orders')->sole();
        $this->assertSame('midtrans', $row->gateway);
        $this->assertSame('pending', $row->status);
        $this->assertLessThanOrEqual(50, strlen($row->gateway_order_id));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9\-_~.]+$/', $row->gateway_order_id);

        Http::assertSent(fn (Request $r) => $r->data()['callbacks']['finish'] === 'https://fe.test/return'
            && $r->data()['transaction_details']['gross_amount'] === 15000
            && $r->data()['transaction_details']['order_id'] === $row->gateway_order_id);
    }

    /** @test */
    public function galat_penyedia_saat_buat_pesanan_502_tanpa_membocorkan_kunci_dan_pesanan_tetap_pending(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        Http::fake(fn () => Http::response(['error_messages' => [self::SERVER_KEY]], 503));

        $res = $this->postOrder($w['studentUser'], $plan->id)->assertStatus(502);

        $this->assertStringNotContainsString(self::SERVER_KEY, $res->getContent());
        $this->assertStringNotContainsString(self::SIGNATURE_KEY, $res->getContent());
        $this->assertSame('payment_gateway_error', $res->json('error.code'));
        $this->assertNull(DB::table('premium_orders')->sole()->payment_url);
    }

    /** @test */
    public function penolakan_permanen_penyedia_422_dan_pesanan_failed(): void
    {
        $w = $this->world();
        $plan = $this->plan();
        Http::fake(fn () => Http::response(['error_messages' => ['x']], 400));

        $this->postOrder($w['studentUser'], $plan->id)->assertStatus(422)->assertJsonPath('error.code', 'payment_gateway_error');

        $row = DB::table('premium_orders')->sole();
        $this->assertSame('failed', $row->status);
        $this->assertSame('gateway_rejected', $row->failure_reason);
    }

    /** @test */
    public function webhook_settlement_dikonfirmasi_inquire_lalu_premium_aktif_dan_kiriman_ulang_duplicate(): void
    {
        $w = $this->world();
        $order = $this->makeOrder($w['student'], $this->plan('monthly', 30, 15000));
        DB::table('premium_orders')->where('id', $order->id)->update(['gateway' => 'midtrans']);
        $order = $order->fresh();
        $this->statusStub();

        $this->notify($order)->assertOk()->assertExactJson(['data' => ['outcome' => 'processed']]);

        $row = DB::table('premium_orders')->where('id', $order->id)->first();
        $this->assertSame('paid', $row->status);
        $this->assertSame('2027-01-09 03:00:00', $this->rawUntil('students', $w['student']->id));
        $this->api('GET', '/api/v1/auth/me', $w['studentUser'])->assertJsonPath('data.is_premium', true);

        $event = DB::table('payment_webhook_events')->sole();
        $this->assertSame(['midtrans', 'paid', 15000, 'processed'], [$event->gateway, $event->gateway_status, (int) $event->amount_idr, $event->outcome]);
        $this->assertStringStartsWith('mt-', $event->event_id);

        // Kiriman ulang yang sama (Midtrans mengirim ulang/ganda): duplicate, tanpa perpanjangan kedua.
        $this->notify($order)->assertOk()->assertExactJson(['data' => ['outcome' => 'duplicate']]);
        $this->assertSame('2027-01-09 03:00:00', $this->rawUntil('students', $w['student']->id));
        $this->assertSame(1, DB::table('payment_webhook_events')->count());
    }

    /** @test */
    public function webhook_tanda_tangan_salah_atau_dari_server_key_401_tanpa_efek(): void
    {
        $w = $this->world();
        $order = $this->makeOrder($w['student'], $this->plan());
        DB::table('premium_orders')->where('id', $order->id)->update(['gateway' => 'midtrans']);
        $order = $order->fresh();
        $this->statusStub();

        $this->notify($order, [], 'kunci-lain')->assertStatus(401)->assertJsonPath('error.code', 'invalid_signature');
        $this->notify($order, [], self::SERVER_KEY)->assertStatus(401);

        $this->assertSame(0, DB::table('payment_webhook_events')->count());
        $this->assertSame('pending', DB::table('premium_orders')->where('id', $order->id)->value('status'));
        Http::assertNothingSent();
    }

    /** @test */
    public function webhook_nominal_beda_422_tanpa_inquire_dan_tanpa_aktivasi(): void
    {
        $w = $this->world();
        $order = $this->makeOrder($w['student'], $this->plan('monthly', 30, 15000));
        DB::table('premium_orders')->where('id', $order->id)->update(['gateway' => 'midtrans']);
        $order = $order->fresh();

        // (a) nominal webhook beda: ditolak sebelum inquire.
        $this->statusStub();
        $this->notify($order, ['gross_amount' => '1000.00'])->assertStatus(422)->assertJsonPath('error.code', 'amount_mismatch');
        Http::assertNothingSent();

        $this->assertSame('pending', DB::table('premium_orders')->where('id', $order->id)->value('status'));
        $this->assertNull($this->rawUntil('students', $w['student']->id));
    }

    /** @test */
    public function webhook_nominal_sama_tetapi_inquire_nominal_beda_422_dan_tidak_aktif(): void
    {
        $w = $this->world();
        $order = $this->makeOrder($w['student'], $this->plan('monthly', 30, 15000));
        DB::table('premium_orders')->where('id', $order->id)->update(['gateway' => 'midtrans']);
        $order = $order->fresh();

        $this->statusStub('settlement', '1000.00');
        $this->notify($order)->assertStatus(422)->assertJsonPath('error.code', 'amount_mismatch');

        $this->assertSame('pending', DB::table('premium_orders')->where('id', $order->id)->value('status'));
        $this->assertNull($this->rawUntil('students', $w['student']->id));
        $this->assertSame('rejected_inquiry_mismatch', DB::table('payment_webhook_events')->sole()->outcome);
    }

    /** @test */
    public function webhook_expire_dan_cancel_diterapkan_hanya_pada_pesanan_pending(): void
    {
        $w = $this->world();
        $a = $this->makeOrder($w['student'], $this->plan('a', 30, 15000));
        DB::table('premium_orders')->where('id', $a->id)->update(['gateway' => 'midtrans']);
        $a = $a->fresh();

        $this->notify($a, ['transaction_status' => 'expire', 'status_code' => '407'])->assertOk()->assertExactJson(['data' => ['outcome' => 'processed']]);
        $this->assertSame('expired', DB::table('premium_orders')->where('id', $a->id)->value('status'));

        $b = $this->makeOrder($w['student'], $this->plan('b', 30, 15000));
        DB::table('premium_orders')->where('id', $b->id)->update(['gateway' => 'midtrans']);
        $b = $b->fresh();

        $this->notify($b, ['transaction_status' => 'cancel'])->assertOk();
        $this->assertSame('failed', DB::table('premium_orders')->where('id', $b->id)->value('status'));
        Http::assertNothingSent(); // status non-paid tidak memanggil Midtrans
    }

    /** @test */
    public function webhook_pending_diabaikan_dan_inquire_gagal_untuk_settlement_503_tanpa_event(): void
    {
        $w = $this->world();
        $order = $this->makeOrder($w['student'], $this->plan());
        DB::table('premium_orders')->where('id', $order->id)->update(['gateway' => 'midtrans']);
        $order = $order->fresh();

        $this->notify($order, ['transaction_status' => 'pending', 'status_code' => '201'])->assertOk()->assertExactJson(['data' => ['outcome' => 'ignored']]);

        // Satu stub tunggal (Http::fake yang dipanggil lagi hanya menambah stub; yang pertama menang).
        $down = true;
        Http::fake(function () use (&$down) {
            if ($down) {
                throw new ConnectionException('timeout');
            }

            return Http::response(['status_code' => '200', 'transaction_status' => 'settlement', 'fraud_status' => 'accept',
                'gross_amount' => '15000.00', 'transaction_id' => 'txn-uji-1'], 200);
        });
        $this->notify($order)->assertStatus(503);

        // Uang masuk tidak hilang: pengiriman ulang diproses utuh setelah Midtrans pulih.
        $this->assertSame(1, DB::table('payment_webhook_events')->count()); // hanya event pending
        $down = false;
        $this->notify($order)->assertOk()->assertExactJson(['data' => ['outcome' => 'processed']]);
        $this->assertSame('paid', DB::table('premium_orders')->where('id', $order->id)->value('status'));
    }

    /** @test */
    public function settlement_tetapi_inquire_masih_pending_503_dan_404_inquire_bukan_galat_pembayaran(): void
    {
        $w = $this->world();
        $order = $this->makeOrder($w['student'], $this->plan());
        DB::table('premium_orders')->where('id', $order->id)->update(['gateway' => 'midtrans']);
        $order = $order->fresh();

        // inquire menjawab 404 (belum ada transaksi di sisi Midtrans) = pending: webhook paid tidak boleh mengaktifkan.
        Http::fake(['api.sandbox.midtrans.com/*' => Http::response(['status_code' => '404'], 404)]);
        $this->notify($order)->assertStatus(503);

        $this->assertSame('pending', DB::table('premium_orders')->where('id', $order->id)->value('status'));
        $this->assertNull($this->rawUntil('students', $w['student']->id));
    }
}
