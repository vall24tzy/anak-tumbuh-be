<?php

namespace Tests\Feature\Payment;

use App\Services\Payment\Exceptions\GatewayRejectedException;
use App\Services\Payment\Exceptions\GatewayUnavailableException;
use App\Services\Payment\Exceptions\InvalidWebhookPayloadException;
use App\Services\Payment\Exceptions\InvalidWebhookSignatureException;
use App\Services\Payment\FakeGateway;
use App\Services\Payment\PaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\PaymentTestHelpers;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PAY-001 (Contract Payment bagian 11, 13; C-1, C-4, N-2): test kontrak antarmuka PaymentGateway. Test yang sama
// wajib lolos untuk adapter nyata (FEAT-PAY-004). Webhook sebagai endpoint HTTP BUKAN bagian task ini (FEAT-PAY-002);
// di sini hanya verifyWebhook() pada level adapter.
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP; jalankan php artisan test lalu laporkan hasilnya.

class FakeGatewayContractTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers, PaymentTestHelpers;

    private const SECRET = 'test-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->payConfig(true, self::SECRET);
    }

    private function gw(): PaymentGateway
    {
        return app(FakeGateway::class);
    }

    private function tx(string $id = 'ATP-1-aaaaaaaa', int $amount = 15000)
    {
        return $this->gw()->createTransaction($id, $amount, $this->t()->addDay(), 'Premium', null);
    }

    private function webhook(array $payload, ?string $secret = self::SECRET, array $headers = []): \App\Services\Payment\GatewayEvent
    {
        // JSON_PRESERVE_ZERO_FRACTION: tanpa flag ini json_encode(25000.0) menulis `25000` (integer) dan kasus pecahan nol tidak teruji.
        $raw = json_encode($payload, JSON_PRESERVE_ZERO_FRACTION);
        $sig = FakeGateway::signature($raw, $secret ?? self::SECRET);

        return $this->gw()->verifyWebhook($raw, $headers ?: [FakeGateway::SIGNATURE_HEADER => $sig]);
    }

    private function base(array $over = []): array
    {
        return $over + ['event_id' => 'evt-1', 'gateway_order_id' => 'ATP-1-aaaaaaaa', 'status' => 'paid', 'amount_idr' => 15000];
    }

    // ---------------------------------------------------------------- createTransaction

    /** @test */
    public function create_transaction_idempoten_per_gateway_order_id(): void
    {
        $a = $this->tx();
        $b = $this->tx();
        $c = $this->tx('ATP-2-bbbbbbbb');

        $this->assertSame($a->paymentUrl, $b->paymentUrl);
        $this->assertSame($a->gatewayReference, $b->gatewayReference);
        $this->assertNotSame($a->paymentUrl, $c->paymentUrl);
        $this->assertSame(2, FakeGateway::transactionCount());
        $this->assertSame('fake', $this->gw()->code());
    }

    /** @test */
    public function create_transaction_klasifikasi_kegagalan_permanen_dan_sementara(): void
    {
        FakeGateway::failNextCreate('rejected');
        try {
            $this->tx();
            $this->fail('GatewayRejectedException diharapkan.');
        } catch (GatewayRejectedException) {
            $this->assertSame(0, FakeGateway::transactionCount());
        }

        FakeGateway::failNextCreate('temporary');
        try {
            $this->tx();
            $this->fail('GatewayUnavailableException diharapkan.');
        } catch (GatewayUnavailableException) {
            $this->assertSame(0, FakeGateway::transactionCount());
        }

        $this->assertNotNull($this->tx()->paymentUrl); // antrean habis: normal lagi
    }

    // ---------------------------------------------------------------- inquire

    /** @test */
    public function inquire_transaksi_tidak_dikenal_pending_tanpa_nominal_dan_status_mengikuti_penyedia(): void
    {
        $this->assertSame('pending', $this->gw()->inquire('ATP-tidak-ada')->status);
        $this->assertNull($this->gw()->inquire('ATP-tidak-ada')->amountIdr);

        $this->tx();
        $this->assertSame('pending', $this->gw()->inquire('ATP-1-aaaaaaaa')->status);

        FakeGateway::setStatus('ATP-1-aaaaaaaa', 'paid');
        $paid = $this->gw()->inquire('ATP-1-aaaaaaaa');
        $this->assertSame('paid', $paid->status);
        $this->assertSame(15000, $paid->amountIdr);
    }

    /** @test */
    public function inquire_gagal_melempar_gateway_unavailable(): void
    {
        FakeGateway::failInquiry();

        $this->expectException(GatewayUnavailableException::class);
        $this->gw()->inquire('ATP-1-aaaaaaaa');
    }

    // ---------------------------------------------------------------- verifyWebhook

    /** @test */
    public function webhook_bertanda_tangan_benar_menghasilkan_objek_netral(): void
    {
        $event = $this->webhook($this->base(['occurred_at' => '2026-12-10T03:04:12Z', 'reference' => 'R-1']));

        $this->assertSame('evt-1', $event->eventId);
        $this->assertSame('ATP-1-aaaaaaaa', $event->gatewayOrderId);
        $this->assertSame('paid', $event->status);
        $this->assertSame(15000, $event->amountIdr);
        $this->assertSame('2026-12-10T03:04:12Z', $event->occurredAt->toIso8601ZuluString());
        $this->assertSame('R-1', $event->gatewayReference);
    }

    /** @test */
    public function webhook_tanda_tangan_salah_hilang_atau_nama_header_beda_huruf(): void
    {
        $raw = json_encode($this->base());

        try {
            $this->gw()->verifyWebhook($raw, [FakeGateway::SIGNATURE_HEADER => 'salah']);
            $this->fail('Tanda tangan salah harus ditolak.');
        } catch (InvalidWebhookSignatureException) {
        }

        try {
            $this->gw()->verifyWebhook($raw, []);
            $this->fail('Tanda tangan hilang harus ditolak.');
        } catch (InvalidWebhookSignatureException) {
        }

        // Nama header tidak peka huruf besar/kecil.
        $ok = $this->gw()->verifyWebhook($raw, ['X-Fake-Signature' => FakeGateway::signature($raw, self::SECRET)]);
        $this->assertSame('evt-1', $ok->eventId);
    }

    /** @test */
    public function webhook_body_diubah_setelah_ditandatangani_ditolak(): void
    {
        $raw = json_encode($this->base());
        $sig = FakeGateway::signature($raw, self::SECRET);

        $this->expectException(InvalidWebhookSignatureException::class);
        $this->gw()->verifyWebhook(str_replace('15000', '1', $raw), [FakeGateway::SIGNATURE_HEADER => $sig]);
    }

    /** @test */
    public function webhook_rahasia_kosong_menolak_semua_event(): void
    {
        $raw = json_encode($this->base());
        $sig = FakeGateway::signature($raw, self::SECRET);
        config(['payment.fake.webhook_secret' => '']);

        $this->expectException(InvalidWebhookSignatureException::class);
        $this->gw()->verifyWebhook($raw, [FakeGateway::SIGNATURE_HEADER => $sig]);
    }

    /** @test */
    public function webhook_status_di_luar_empat_nilai_dipetakan_ke_pending_C4(): void
    {
        foreach (['refunded', 'chargeback', 'apa_ini', 'PAID'] as $raw) {
            $event = $this->webhook($this->base(['status' => $raw]));
            $this->assertSame($raw === 'PAID' ? 'paid' : 'pending', $event->status, $raw);
        }

        $this->assertSame('pending', $this->webhook(['event_id' => 'e', 'gateway_order_id' => 'x'])->status); // status hilang
    }

    /** @test */
    public function webhook_nominal_bukan_bilangan_bulat_ditolak_tidak_dibulatkan_C4(): void
    {
        foreach (['25000.50', 25000.5, 25000.0, 'dua puluh', [1]] as $bad) {
            try {
                $this->webhook($this->base(['amount_idr' => $bad]));
                $this->fail('amount_idr ' . json_encode($bad, JSON_PRESERVE_ZERO_FRACTION) . ' seharusnya ditolak.');
            } catch (InvalidWebhookPayloadException) {
            }
        }

        $this->assertSame(25000, $this->webhook($this->base(['amount_idr' => '25000']))->amountIdr);
    }

    /** @test */
    public function webhook_nominal_boleh_kosong_untuk_status_selain_paid_C1(): void
    {
        foreach (['failed', 'expired', 'pending'] as $status) {
            $event = $this->webhook(['event_id' => 'e-' . $status, 'gateway_order_id' => 'x', 'status' => $status]);
            $this->assertNull($event->amountIdr);
            $this->assertSame($status, $event->status);
        }
    }

    /** @test */
    public function webhook_field_wajib_hilang_atau_bukan_json_ditolak(): void
    {
        foreach ([['gateway_order_id' => 'x'], ['event_id' => 'e'], ['event_id' => '', 'gateway_order_id' => 'x']] as $payload) {
            try {
                $this->webhook($payload);
                $this->fail('Payload tidak lengkap harus ditolak.');
            } catch (InvalidWebhookPayloadException) {
            }
        }

        $raw = 'bukan json';
        $this->expectException(InvalidWebhookPayloadException::class);
        $this->gw()->verifyWebhook($raw, [FakeGateway::SIGNATURE_HEADER => FakeGateway::signature($raw, self::SECRET)]);
    }
}
