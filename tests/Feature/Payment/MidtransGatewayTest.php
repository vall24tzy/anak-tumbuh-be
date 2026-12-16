<?php

namespace Tests\Feature\Payment;

use App\Exceptions\ApiException;
use App\Services\Payment\Exceptions\GatewayRejectedException;
use App\Services\Payment\Exceptions\GatewayUnavailableException;
use App\Services\Payment\Exceptions\InvalidWebhookPayloadException;
use App\Services\Payment\Exceptions\InvalidWebhookSignatureException;
use App\Services\Payment\FakeGateway;
use App\Services\Payment\MidtransGateway;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentGatewayManager;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\PaymentTestHelpers;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PAY-004 tahap 1: test kontrak PaymentGateway untuk MidtransGateway (setara FakeGatewayContractTest) plus perilaku
// khusus penyedia. SEMUA panggilan keluar memakai Http::fake: tidak ada jaringan, tidak ada kunci sungguhan.
// Nilai kunci di bawah adalah string uji, bukan kunci Midtrans.
//
// STATUS EKSEKUSI: hasil sah hanya dari komputer lokal Pemilik. Sandbox pembanding dicatat di docs/team-log/FEAT-PAY-004.md.

class MidtransGatewayTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers, PaymentTestHelpers;

    private const SERVER_KEY = 'SB-Mid-server-UJI-AAAA';
    private const SIGNATURE_KEY = 'SIG-UJI-BARU-BBBB';
    private const SIGNATURE_OLD = 'SIG-UJI-LAMA-CCCC';
    private const ORDER = 'ATP-1-aaaaaaaa';

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->midConfig();
    }

    private function midConfig(string $env = 'sandbox'): void
    {
        config([
            'payment.gateway'                       => 'midtrans',
            'payment.fake.enabled'                  => false,
            'payment.fake.webhook_secret'           => null,
            'payment.midtrans.environment'          => $env,
            'payment.midtrans.server_key'           => self::SERVER_KEY,
            'payment.midtrans.signature_key'        => self::SIGNATURE_KEY,
            'payment.midtrans.signature_key_previous' => null,
            'payment.order_ttl_minutes'             => 1440,
            'payment.return_url'                    => null,
        ]);

        Cache::flush();
    }

    private ?\Closure $stub = null;

    /**
     * Http::fake() yang dipanggil lagi MENAMBAH stub (yang pertama menang), jadi untuk loop varian respons dipakai satu
     * stub tunggal yang membaca $this->stub. Argumen: respons (Http::response) atau closure (boleh melempar).
     */
    private function respond(mixed $response): void
    {
        if ($this->stub === null) {
            Http::fake(fn () => ($this->stub)());
        }

        $this->stub = $response instanceof \Closure ? $response : fn () => $response;
    }

    private function gw(): PaymentGateway
    {
        return app(MidtransGateway::class);
    }

    private function create(string $id = self::ORDER, int $amount = 15000, ?CarbonImmutable $expires = null, ?string $return = null)
    {
        return $this->gw()->createTransaction($id, $amount, $expires ?? $this->t()->addDay(), 'Premium', $return);
    }

    private function snapOk(array $over = []): void
    {
        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response($over + [
                'token'        => 'tok-uji',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/tok-uji',
            ], 201),
        ]);
    }

    /** Notifikasi bertanda tangan: SHA512(order_id + status_code + gross_amount + kunci), string mentah. */
    private function notif(array $over = [], ?string $key = self::SIGNATURE_KEY, bool $sign = true): string
    {
        $p = $over + [
            'transaction_time'   => '2026-12-10 10:04:12',
            'transaction_status' => 'settlement',
            'transaction_id'     => 'txn-uji-0001',
            'status_message'     => 'midtrans payment notification',
            'status_code'        => '200',
            'payment_type'       => 'qris',
            'order_id'           => self::ORDER,
            'gross_amount'       => '15000.00',
            'fraud_status'       => 'accept',
            'currency'           => 'IDR',
        ];

        if ($sign) {
            $p['signature_key'] = $over['signature_key'] ?? hash('sha512', $p['order_id'] . $p['status_code'] . $p['gross_amount'] . $key);
        }

        return json_encode($p, JSON_PRESERVE_ZERO_FRACTION);
    }

    private function verify(string $raw)
    {
        return $this->gw()->verifyWebhook($raw, []);
    }

    // ================================================================ createTransaction

    /** @test */
    public function create_transaction_sukses_mengirim_permintaan_sesuai_lampiran(): void
    {
        $this->snapOk();

        $tx = $this->create(self::ORDER, 15000, $this->t()->addDay(), 'https://fe.test/return');

        $this->assertSame('midtrans', $this->gw()->code());
        $this->assertSame('https://app.sandbox.midtrans.com/snap/v2/vtweb/tok-uji', $tx->paymentUrl);
        $this->assertNull($tx->gatewayReference);
        $this->assertSame($this->t()->addDay()->getTimestamp(), $tx->expiresAt->getTimestamp());

        Http::assertSent(function (Request $r) {
            $body = $r->data();

            return $r->method() === 'POST'
                && $r->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
                && $r->header('Authorization') === ['Basic ' . base64_encode(self::SERVER_KEY . ':')]
                && $r->header('Accept')[0] === 'application/json'
                && $body['transaction_details'] === ['order_id' => self::ORDER, 'gross_amount' => 15000]
                && is_int($body['transaction_details']['gross_amount'])
                && $body['expiry'] === ['unit' => 'minute', 'duration' => 1440]
                && $body['callbacks'] === ['finish' => 'https://fe.test/return']
                && !array_key_exists('customer_details', $body);
        });
    }

    /** @test */
    public function create_transaction_production_memakai_host_production_dan_tanpa_callbacks_bila_return_url_kosong(): void
    {
        $this->midConfig('production');
        Http::fake(['app.midtrans.com/snap/v1/transactions' => Http::response(['token' => 't', 'redirect_url' => 'https://app.midtrans.com/snap/v2/vtweb/t'], 201)]);

        $this->assertSame('https://app.midtrans.com/snap/v2/vtweb/t', $this->create()->paymentUrl);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://app.midtrans.com/snap/v1/transactions' && !array_key_exists('callbacks', $r->data()));
    }

    /** @test */
    public function expiry_diselaraskan_dengan_expires_at_dan_dijepit_5_menit_sampai_7_hari(): void
    {
        $this->snapOk();

        $this->create(self::ORDER, 15000, $this->t()->addHours(2));
        $this->create(self::ORDER, 15000, $this->t()->addMinutes(1));   // di bawah minimum
        $this->create(self::ORDER, 15000, $this->t()->addDays(30));     // di atas maksimum
        $this->create(self::ORDER, 15000, $this->t()->addSeconds(90));  // dibulatkan ke atas lalu dijepit

        $durations = [];
        Http::assertSent(function (Request $r) use (&$durations) {
            $durations[] = $r->data()['expiry']['duration'];

            return true;
        });

        $this->assertSame([120, 5, 10080, 5], $durations);
    }

    /** @test */
    public function order_id_terlarang_atau_terlalu_panjang_ditolak_permanen_tanpa_jaringan(): void
    {
        $this->snapOk();

        foreach ([str_repeat('A', 51), 'ATP 1 spasi', 'ATP/1', 'ATP#1', ''] as $bad) {
            try {
                $this->create($bad);
                $this->fail("order_id '{$bad}' seharusnya ditolak.");
            } catch (GatewayRejectedException) {
            }
        }

        Http::assertNothingSent(); // ditolak sebelum jaringan

        $this->assertNotNull($this->create(str_repeat('A', 50))->paymentUrl);   // tepat 50 boleh
        $this->assertNotNull($this->create('ATP-1_a~b.c')->paymentUrl);          // simbol yang diizinkan

        try {
            $this->create(self::ORDER, 0);
            $this->fail('Nominal nol harus ditolak.');
        } catch (GatewayRejectedException) {
        }
    }

    /** @test */
    public function create_transaction_klasifikasi_kegagalan_permanen_dan_sementara(): void
    {
        foreach ([400, 404, 406, 409, 422] as $status) {
            $this->respond(Http::response(['error_messages' => ['x']], $status));
            try {
                $this->create();
                $this->fail("HTTP {$status} seharusnya GatewayRejectedException.");
            } catch (GatewayRejectedException) {
            }
        }

        foreach ([401, 403, 408, 429, 500, 502, 503, 504] as $status) {
            $this->respond(Http::response('x', $status));
            try {
                $this->create();
                $this->fail("HTTP {$status} seharusnya GatewayUnavailableException.");
            } catch (GatewayUnavailableException) {
            }
        }

        $this->respond(fn () => throw new ConnectionException('timeout'));
        $this->expectException(GatewayUnavailableException::class);
        $this->create();
    }

    /** @test */
    public function respons_sukses_tanpa_redirect_url_atau_bukan_https_dianggap_sementara(): void
    {
        foreach ([['token' => 't'], ['token' => 't', 'redirect_url' => 'http://app.sandbox.midtrans.com/x'], ['redirect_url' => 123]] as $body) {
            $this->respond(Http::response($body, 201));
            try {
                $this->create();
                $this->fail('Respons tanpa redirect_url https harus ditolak.');
            } catch (GatewayUnavailableException) {
            }
        }

        $this->assertTrue(true);
    }

    /** @test */
    public function kunci_server_kosong_sementara_dan_tidak_ada_permintaan_keluar(): void
    {
        config(['payment.midtrans.server_key' => '']);
        Http::fake();

        try {
            $this->create();
            $this->fail('Kunci kosong harus GatewayUnavailableException.');
        } catch (GatewayUnavailableException) {
        }

        Http::assertNothingSent();
    }

    /** @test */
    public function galat_dan_log_tidak_membocorkan_kunci_atau_isi_respons_penyedia(): void
    {
        Log::spy();
        $marker = 'ISI-RESPONS-RAHASIA-XYZ';

        foreach ([400, 401, 500] as $status) {
            $this->respond(Http::response(['error_messages' => [$marker], 'key' => self::SERVER_KEY], $status));
            try {
                $this->create();
            } catch (GatewayRejectedException|GatewayUnavailableException $e) {
                $this->assertStringNotContainsString(self::SERVER_KEY, $e->getMessage());
                $this->assertStringNotContainsString($marker, $e->getMessage());
            }
        }

        $this->respond(Http::response(['error_messages' => [$marker]], 500));
        try {
            $this->gw()->inquire(self::ORDER);
        } catch (GatewayUnavailableException $e) {
            $this->assertStringNotContainsString($marker, $e->getMessage());
        }

        Log::shouldHaveReceived('warning')->atLeast()->once()->withArgs(function ($message, $context = []) use ($marker) {
            $all = json_encode([$message, $context]);

            return !str_contains($all, self::SERVER_KEY) && !str_contains($all, $marker) && !str_contains($all, self::SIGNATURE_KEY);
        });
    }

    // ================================================================ verifyWebhook

    /** @test */
    public function webhook_settlement_bertanda_tangan_benar_menghasilkan_objek_netral(): void
    {
        $event = $this->verify($this->notif());

        $this->assertSame(self::ORDER, $event->gatewayOrderId);
        $this->assertSame('paid', $event->status);
        $this->assertSame(15000, $event->amountIdr);
        $this->assertSame('txn-uji-0001', $event->gatewayReference);
        $this->assertNull($event->occurredAt);
        $this->assertLessThanOrEqual(100, strlen($event->eventId));
    }

    /** @test */
    public function webhook_event_id_sama_pada_kiriman_ulang_dan_berbeda_bila_status_berubah(): void
    {
        $a = $this->verify($this->notif());
        $b = $this->verify($this->notif());
        $pending = $this->verify($this->notif(['transaction_status' => 'pending', 'status_code' => '201', 'fraud_status' => 'accept']));
        $other = $this->verify($this->notif(['transaction_id' => 'txn-uji-0002']));

        $this->assertSame($a->eventId, $b->eventId);
        $this->assertNotSame($a->eventId, $pending->eventId);
        $this->assertNotSame($a->eventId, $other->eventId);
    }

    /** @test */
    public function webhook_tanda_tangan_salah_hilang_atau_body_diubah_ditolak(): void
    {
        $bad = [
            $this->notif(['signature_key' => str_repeat('a', 128)]),
            $this->notif([], self::SIGNATURE_KEY, false),
            $this->notif([], 'kunci-lain'),
            str_replace('15000.00', '1.00', $this->notif()),
            str_replace('"200"', '"201"', $this->notif()),
            str_replace(self::ORDER, 'ATP-2-bbbbbbbb', $this->notif()),
        ];

        foreach ($bad as $i => $raw) {
            try {
                $this->verify($raw);
                $this->fail("Kasus {$i} seharusnya ditolak.");
            } catch (InvalidWebhookSignatureException) {
            }
        }

        $this->assertTrue(true);
    }

    /** @test */
    public function webhook_ditandatangani_server_key_ditolak_kunci_tanda_tangan_terpisah(): void
    {
        $this->expectException(InvalidWebhookSignatureException::class);
        $this->verify($this->notif([], self::SERVER_KEY));
    }

    /** @test */
    public function webhook_rotasi_kunci_lama_dan_baru_diterima_bersamaan_lainnya_tidak(): void
    {
        $this->assertSame('paid', $this->verify($this->notif())->status);

        // Tanpa kunci sebelumnya: kunci lama ditolak.
        try {
            $this->verify($this->notif([], self::SIGNATURE_OLD));
            $this->fail('Kunci lama tanpa rotasi harus ditolak.');
        } catch (InvalidWebhookSignatureException) {
        }

        config(['payment.midtrans.signature_key_previous' => self::SIGNATURE_OLD]);
        $this->assertSame('paid', $this->verify($this->notif([], self::SIGNATURE_OLD))->status);
        $this->assertSame('paid', $this->verify($this->notif([], self::SIGNATURE_KEY))->status);

        $this->expectException(InvalidWebhookSignatureException::class);
        $this->verify($this->notif([], 'kunci-ketiga'));
    }

    /** @test */
    public function webhook_kunci_tanda_tangan_kosong_menolak_semua_event(): void
    {
        $raw = $this->notif();
        config(['payment.midtrans.signature_key' => '', 'payment.midtrans.signature_key_previous' => null]);

        $this->expectException(InvalidWebhookSignatureException::class);
        $this->verify($raw);
    }

    /** @test */
    public function webhook_gross_amount_dihitung_dari_string_mentah_bukan_angka(): void
    {
        // Ditandatangani atas "15000.00" tetapi dikirim sebagai angka JSON: bahan tanda tangan tidak dapat direkonstruksi.
        $p = json_decode($this->notif(), true);
        $p['gross_amount'] = 15000.00;
        try {
            $this->verify(json_encode($p, JSON_PRESERVE_ZERO_FRACTION));
            $this->fail('gross_amount bukan string harus ditolak.');
        } catch (InvalidWebhookSignatureException) {
        }

        // Tanda tangan atas "15000" TIDAK cocok bila string yang dikirim "15000.00" (string mentah dipakai apa adanya).
        $p2 = json_decode($this->notif(), true);
        $p2['signature_key'] = hash('sha512', self::ORDER . '200' . '15000' . self::SIGNATURE_KEY);
        try {
            $this->verify(json_encode($p2));
            $this->fail('String mentah harus dipakai apa adanya.');
        } catch (InvalidWebhookSignatureException) {
        }

        // Bentuk "15000" tanpa desimal yang ditandatangani konsisten tetap sah.
        $this->assertSame(15000, $this->verify($this->notif(['gross_amount' => '15000']))->amountIdr);
    }

    /** @test */
    public function webhook_body_bukan_json_atau_bahan_tanda_tangan_hilang_ditolak_sebagai_tanda_tangan_tidak_valid(): void
    {
        foreach (['bukan json', '[]', '"x"', json_encode(['order_id' => self::ORDER]), json_encode(['signature_key' => 'x'])] as $raw) {
            try {
                $this->verify($raw);
                $this->fail('Body ini harus ditolak.');
            } catch (InvalidWebhookSignatureException) {
            }
        }

        $this->assertTrue(true);
    }

    /** @test */
    public function webhook_header_diabaikan_tanda_tangan_ada_di_body(): void
    {
        $event = $this->gw()->verifyWebhook($this->notif(), ['X-Fake-Signature' => 'apa-saja']);

        $this->assertSame('paid', $event->status);
    }

    /**
     * @test
     * @dataProvider statusMatrix
     */
    public function webhook_pemetaan_status_penyedia_ke_empat_status_netral(string $status, string $code, ?string $fraud, string $expected): void
    {
        $over = ['transaction_status' => $status, 'status_code' => $code];
        if ($fraud === null) {
            $p = json_decode($this->notif($over), true);
            unset($p['fraud_status'], $p['signature_key']);
            $p['signature_key'] = hash('sha512', $p['order_id'] . $p['status_code'] . $p['gross_amount'] . self::SIGNATURE_KEY);
            $raw = json_encode($p);
        } else {
            $raw = $this->notif($over + ['fraud_status' => $fraud]);
        }

        $this->assertSame($expected, $this->verify($raw)->status);
    }

    public static function statusMatrix(): array
    {
        return [
            'settlement 200 accept'            => ['settlement', '200', 'accept', 'paid'],
            'settlement 200 tanpa fraud'       => ['settlement', '200', null, 'paid'],
            'capture accept'                   => ['capture', '200', 'accept', 'paid'],
            'capture tanpa fraud_status (kartu)' => ['capture', '200', null, 'pending'],
            'capture challenge'                => ['capture', '200', 'challenge', 'pending'],
            'capture deny'                     => ['capture', '200', 'deny', 'failed'],
            'settlement tapi status_code 201'  => ['settlement', '201', 'accept', 'pending'],
            'settlement fraud deny'            => ['settlement', '200', 'deny', 'failed'],
            'pending'                          => ['pending', '201', 'accept', 'pending'],
            'expire'                           => ['expire', '407', 'accept', 'expired'],
            'cancel'                           => ['cancel', '200', 'accept', 'failed'],
            'deny'                             => ['deny', '202', 'accept', 'failed'],
            'failure'                          => ['failure', '202', 'accept', 'failed'],
            'authorize (di luar empat nilai)'  => ['authorize', '200', 'accept', 'pending'],
            'refund (di luar empat nilai)'     => ['refund', '200', 'accept', 'pending'],
            'partial_refund'                   => ['partial_refund', '200', 'accept', 'pending'],
            'tidak dikenal'                    => ['apa_ini', '200', 'accept', 'pending'],
            'huruf besar'                      => ['SETTLEMENT', '200', 'accept', 'paid'],
        ];
    }

    /** @test */
    public function webhook_nominal_bukan_bilangan_bulat_ditolak_tidak_dibulatkan_dan_transaction_status_wajib(): void
    {
        foreach (['15000.50', '15000,00', 'abc', '-15000.00', '15000.00.00'] as $bad) {
            try {
                $this->verify($this->notif(['gross_amount' => $bad]));
                $this->fail("gross_amount '{$bad}' seharusnya ditolak.");
            } catch (InvalidWebhookPayloadException) {
            }
        }

        $this->assertSame(25000, $this->verify($this->notif(['gross_amount' => '25000.00']))->amountIdr);
        $this->assertSame(25000, $this->verify($this->notif(['gross_amount' => '25000.0']))->amountIdr);

        $p = json_decode($this->notif(), true);
        unset($p['transaction_status'], $p['signature_key']);
        $p['signature_key'] = hash('sha512', $p['order_id'] . $p['status_code'] . $p['gross_amount'] . self::SIGNATURE_KEY);

        $this->expectException(InvalidWebhookPayloadException::class);
        $this->verify(json_encode($p));
    }

    // ================================================================ inquire

    private function statusUrl(string $env = 'sandbox'): string
    {
        return ($env === 'sandbox' ? 'api.sandbox.midtrans.com' : 'api.midtrans.com') . '/v2/' . self::ORDER . '/status';
    }

    /** @test */
    public function inquire_settlement_paid_dengan_nominal_dan_host_api_berbeda_dari_host_snap(): void
    {
        Http::fake([$this->statusUrl() => Http::response([
            'status_code' => '200', 'transaction_status' => 'settlement', 'fraud_status' => 'accept',
            'gross_amount' => '15000.00', 'transaction_id' => 'txn-uji-0001', 'order_id' => self::ORDER,
        ], 200)]);

        $r = $this->gw()->inquire(self::ORDER);

        $this->assertSame('paid', $r->status);
        $this->assertSame(15000, $r->amountIdr);
        $this->assertSame('txn-uji-0001', $r->gatewayReference);

        Http::assertSent(fn (Request $q) => $q->method() === 'GET'
            && $q->url() === 'https://api.sandbox.midtrans.com/v2/' . self::ORDER . '/status'
            && $q->header('Authorization') === ['Basic ' . base64_encode(self::SERVER_KEY . ':')]);
    }

    /** @test */
    public function inquire_production_memakai_host_api_production(): void
    {
        $this->midConfig('production');
        Http::fake([$this->statusUrl('production') => Http::response(['status_code' => '201', 'transaction_status' => 'pending', 'gross_amount' => '15000.00'], 200)]);

        $this->assertSame('pending', $this->gw()->inquire(self::ORDER)->status);
        Http::assertSent(fn (Request $q) => $q->url() === 'https://api.midtrans.com/v2/' . self::ORDER . '/status');
    }

    /** @test */
    public function inquire_belum_ada_transaksi_404_atau_payment_not_found_adalah_pending_bukan_galat(): void
    {
        $variants = [
            Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404),
            Http::response('', 404),
            Http::response(['status_code' => '404', 'status_message' => 'whatever'], 200),
            Http::response(['status_code' => '200', 'status_message' => 'Payment not found'], 200),
            Http::response(['status_code' => '404', 'status_message' => 'Payment Not Found'], 200),
        ];

        foreach ($variants as $i => $response) {
            $this->respond($response);
            $r = $this->gw()->inquire(self::ORDER);
            $this->assertSame('pending', $r->status, "varian {$i}");
            $this->assertNull($r->amountIdr);
        }
    }

    /** @test */
    public function inquire_status_lain_dipetakan(): void
    {
        foreach ([['pending', '201', 'pending'], ['capture', '200', 'pending'], ['expire', '407', 'expired'], ['cancel', '200', 'failed'], ['deny', '202', 'failed'], ['refund', '200', 'pending']] as [$mt, $code, $expected]) {
            $this->respond(Http::response(['status_code' => $code, 'transaction_status' => $mt, 'gross_amount' => '15000.00'], 200));
            $this->assertSame($expected, $this->gw()->inquire(self::ORDER)->status, $mt);
        }
    }

    /** @test */
    public function inquire_galat_penyedia_dan_respons_tak_terbaca_adalah_unavailable(): void
    {
        foreach ([401, 403, 429, 500, 503] as $status) {
            $this->respond(Http::response('x', $status));
            try {
                $this->gw()->inquire(self::ORDER);
                $this->fail("HTTP {$status} seharusnya GatewayUnavailableException.");
            } catch (GatewayUnavailableException) {
            }
        }

        foreach ([Http::response('bukan json', 200), Http::response(['status_code' => '200'], 200)] as $response) {
            $this->respond($response);
            try {
                $this->gw()->inquire(self::ORDER);
                $this->fail('Respons tak terbaca harus GatewayUnavailableException.');
            } catch (GatewayUnavailableException) {
            }
        }

        $this->respond(fn () => throw new ConnectionException('timeout'));
        $this->expectException(GatewayUnavailableException::class);
        $this->gw()->inquire(self::ORDER);
    }

    /** @test */
    public function inquire_order_id_di_url_di_encode(): void
    {
        Http::fake(['*' => Http::response(['status_code' => '404'], 404)]);
        $this->gw()->inquire('ATP 1/x');

        Http::assertSent(fn (Request $q) => str_contains($q->url(), '/v2/ATP%201%2Fx/status'));
    }

    // ================================================================ PaymentGatewayManager

    /** @test */
    public function manager_melayani_midtrans_hanya_bila_lingkungan_dan_kedua_kunci_lengkap(): void
    {
        $this->assertInstanceOf(MidtransGateway::class, app(PaymentGatewayManager::class)->gateway());

        foreach ([
            ['payment.midtrans.server_key', ''],
            ['payment.midtrans.server_key', null],
            ['payment.midtrans.signature_key', ''],
            ['payment.midtrans.signature_key', null],
            ['payment.midtrans.environment', 'staging'],
            ['payment.midtrans.environment', null],
        ] as [$key, $value]) {
            $this->midConfig();
            config([$key => $value]);

            try {
                app(PaymentGatewayManager::class)->gateway();
                $this->fail("{$key}=" . var_export($value, true) . ' seharusnya 503.');
            } catch (ApiException $e) {
                $this->assertSame(503, $e->status());
                $this->assertSame('gateway_not_configured', $e->details()[0]['reason'] ?? null);
            }
        }
    }

    /** @test */
    public function manager_fake_tetap_hanya_dengan_aturan_yang_ada_dan_tidak_terpengaruh_kunci_midtrans(): void
    {
        $this->payConfig(true, 'test-secret'); // gateway=fake
        $this->assertInstanceOf(FakeGateway::class, app(PaymentGatewayManager::class)->gateway());

        $this->payConfig(false, 'test-secret');
        try {
            app(PaymentGatewayManager::class)->gateway();
            $this->fail('fake nonaktif harus 503.');
        } catch (ApiException $e) {
            $this->assertSame('fake_disabled', $e->details()[0]['reason'] ?? null);
        }
    }
}
