<?php

namespace Tests\Feature\Payment;

use App\Models\AuditLog;
use App\Models\PremiumOrder;
use App\Services\Payment\FakeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Concerns\PaymentTestHelpers;
use Tests\Concerns\PremiumTestHelpers;
use Tests\TestCase;

// FEAT-PAY-002 (Contract Payment 7.1, 7.2, 9, 13; errata DB 1.3; SoT FEAT bagian 9). POST /api/v1/webhooks/payment
// dengan FakeGateway (tanpa jaringan). Waktu dibekukan pada T = 2026-12-10 03:00:00 UTC.
//
// STATUS EKSEKUSI: ditulis tanpa menjalankan PHP; jalankan php artisan test lalu laporkan hasilnya.
// Dua webhook yang benar-benar serentak tidak dapat dibuktikan di dalam RefreshDatabase (satu koneksi): dibuktikan
// lewat urutan kunci (DB::listen), bentrok kunci unik yang disimulasikan, dan satu uji manual (team log).

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase, PremiumTestHelpers, PaymentTestHelpers;

    private const SECRET = 'test-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeNow();
        $this->payConfig(true, self::SECRET);
    }

    // ---------------------------------------------------------------- helper

    private function send(array $payload, ?string $secret = self::SECRET, array $server = [], ?string $raw = null)
    {
        $raw ??= json_encode($payload, JSON_PRESERVE_ZERO_FRACTION);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

        if ($secret !== null) {
            $headers['HTTP_X_FAKE_SIGNATURE'] = FakeGateway::signature($raw, $secret);
        }

        return $this->call('POST', '/api/v1/webhooks/payment', [], [], [], array_replace($headers, $server), $raw);
    }

    private function payload(PremiumOrder $order, array $over = []): array
    {
        return $over + [
            'event_id'         => 'evt-' . Str::lower(Str::random(8)),
            'gateway_order_id' => $order->gateway_order_id,
            'status'           => 'paid',
            'amount_idr'       => (int) $order->amount_idr,
        ];
    }

    /** Sisi "penyedia" menyatakan transaksi paid dengan nominal pesanan. */
    private function providerPaid(PremiumOrder $order, ?int $amount = null): void
    {
        FakeGateway::setStatus($order->gateway_order_id, 'paid', $amount ?? (int) $order->amount_idr);
    }

    private function events()
    {
        return DB::table('payment_webhook_events')->orderBy('id')->get();
    }

    private function pending(array $w, ?string $code = null): PremiumOrder
    {
        return $this->makeOrder($w['student'], $this->plan($code ?? 'monthly', 30, 15000));
    }

    // ---------------------------------------------------------------- tanda tangan (7.1 butir 1)

    /** @test */
    public function tanda_tangan_salah_atau_hilang_401_tanpa_baris_event_dan_tanpa_efek(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $this->providerPaid($order);
        $raw = json_encode($this->payload($order));

        $this->send([], null, [], $raw)->assertStatus(401)->assertJsonPath('error.code', 'invalid_signature');
        $this->send([], 'rahasia-lain', [], $raw)->assertStatus(401)->assertJsonPath('error.code', 'invalid_signature');

        // Body diubah setelah ditandatangani.
        $this->send([], self::SECRET, ['HTTP_X_FAKE_SIGNATURE' => FakeGateway::signature($raw, self::SECRET)], str_replace('paid', 'failed', $raw))
            ->assertStatus(401);

        $this->assertCount(0, $this->events());
        $this->assertSame('pending', $this->orderRow($order->id)->status);
        $this->assertNull($this->rawUntil('students', $w['student']->id));
    }

    /** @test */
    public function endpoint_publik_tanpa_jwt_dan_hanya_post(): void
    {
        $this->world();

        $this->get('/api/v1/webhooks/payment')->assertStatus(405);
        $this->send(['event_id' => 'x', 'gateway_order_id' => 'y', 'status' => 'pending'])->assertStatus(422); // tanda tangan sah, pesanan tidak ada; bukan 401 dari jwt
    }

    // ---------------------------------------------------------------- paid diproses (7.1 butir 7-8, 7.2)

    /** @test */
    public function paid_terverifikasi_diaktifkan_event_processed_audit_dan_premium_aktif_di_request_berikutnya(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $this->providerPaid($order);

        $res = $this->send($this->payload($order, ['event_id' => 'evt-1', 'occurred_at' => '2026-12-10T03:00:00Z']))->assertOk();
        $res->assertExactJson(['data' => ['outcome' => 'processed']]);

        $row = $this->orderRow($order->id);
        $this->assertSame('paid', $row->status);
        $this->assertSame('2026-12-10 03:00:00', $row->paid_at);
        $this->assertSame('2026-12-10 03:00:00', $row->activated_from);
        $this->assertSame('2027-01-09 03:00:00', $row->activated_until);
        $this->assertSame('2027-01-09 03:00:00', $this->rawUntil('students', $w['student']->id));

        $event = $this->events()->sole();
        $this->assertSame(['fake', 'evt-1', $order->id, $order->gateway_order_id, 'paid', 15000, 'processed'],
            [$event->gateway, $event->event_id, (int) $event->order_id, $event->gateway_order_id, $event->gateway_status, (int) $event->amount_idr, $event->outcome]);
        $this->assertSame('2026-12-10 03:00:00', $event->received_at);
        $this->assertSame('2026-12-10 03:00:00', $event->occurred_at);

        $log = AuditLog::where('action', 'premium_order_paid')->sole();
        $this->assertSame($w['studentUser']->id, (int) $log->actor_user_id);
        $this->assertSame('premium_order', $log->entity_type);
        $this->assertSame($order->id, (int) $log->entity_id);

        // Premium berlaku pada request siswa berikutnya dengan token yang sama (dibaca dari database).
        $this->api('GET', '/api/v1/auth/me', $w['studentUser'])
            ->assertJsonPath('data.is_premium', true)
            ->assertJsonPath('data.premium_until', '2027-01-09T03:00:00Z');
    }

    /** @test */
    public function pesanan_pending_tanpa_payment_url_tetap_diproses_N1(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $this->assertNull($order->payment_url);
        $this->providerPaid($order);

        $this->send($this->payload($order))->assertOk()->assertJsonPath('data.outcome', 'processed');
        $this->assertSame('paid', $this->orderRow($order->id)->status);
    }

    /** @test */
    public function webhook_yang_sama_dua_kali_memperpanjang_sekali_dan_kedua_duplicate(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $this->providerPaid($order);
        $payload = $this->payload($order, ['event_id' => 'evt-dup']);

        $this->send($payload)->assertOk()->assertJsonPath('data.outcome', 'processed');
        $until = $this->rawUntil('students', $w['student']->id);

        $this->travelTo($this->t()->addDays(2));
        $this->send($payload)->assertOk()->assertJsonPath('data.outcome', 'duplicate');

        $this->assertSame($until, $this->rawUntil('students', $w['student']->id));
        $this->assertCount(1, $this->events());
        $this->assertSame(1, AuditLog::where('action', 'premium_order_paid')->count());
    }

    /** @test */
    public function event_berbeda_untuk_pesanan_yang_sudah_paid_ignored_tanpa_inquiry_dan_tanpa_perpanjangan_C2(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $this->providerPaid($order);
        $this->send($this->payload($order, ['event_id' => 'evt-a']))->assertOk();
        $until = $this->rawUntil('students', $w['student']->id);

        FakeGateway::failInquiry(); // seandainya inquiry dipanggil, jawabannya 503; 200 membuktikan inquiry tidak dipanggil

        $this->send($this->payload($order, ['event_id' => 'evt-b']))->assertOk()->assertJsonPath('data.outcome', 'ignored');

        $this->assertSame($until, $this->rawUntil('students', $w['student']->id));
        $events = $this->events();
        $this->assertCount(2, $events);
        $this->assertSame('ignored', $events[1]->outcome); // baris event ignored TERCATAT
    }

    // ---------------------------------------------------------------- pesanan tidak ada / penyedia berbeda

    /** @test */
    public function pesanan_tidak_dikenal_422_order_not_found_event_dicatat_tanpa_order_id(): void
    {
        $this->world();

        $this->send(['event_id' => 'evt-x', 'gateway_order_id' => 'ATP-TIDAK-ADA', 'status' => 'paid', 'amount_idr' => 15000])
            ->assertStatus(422)->assertJsonPath('error.code', 'order_not_found');

        $event = $this->events()->sole();
        $this->assertSame('rejected_order_not_found', $event->outcome);
        $this->assertNull($event->order_id);
        $this->assertSame('ATP-TIDAK-ADA', $event->gateway_order_id);
    }

    /** @test */
    public function pesanan_milik_penyedia_lain_diperlakukan_order_not_found(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        DB::table('premium_orders')->where('id', $order->id)->update(['gateway' => 'midtrans']);
        $this->providerPaid($order);

        $this->send($this->payload($order))->assertStatus(422)->assertJsonPath('error.code', 'order_not_found');

        $this->assertSame('pending', $this->orderRow($order->id)->status);
        $this->assertSame('rejected_order_not_found', $this->events()->sole()->outcome);
    }

    // ---------------------------------------------------------------- nominal

    /** @test */
    public function nominal_webhook_beda_atau_kosong_untuk_paid_422_webhook_amount_pesanan_tidak_berubah(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $this->providerPaid($order);

        $beda = $this->send($this->payload($order, ['event_id' => 'e-beda', 'amount_idr' => 1]))->assertStatus(422);
        $beda->assertJsonPath('error.code', 'amount_mismatch');
        $this->assertSame('webhook_amount', $beda->json('error.details.0.reason'));

        $kosong = $this->payload($order, ['event_id' => 'e-kosong']);
        unset($kosong['amount_idr']);
        $this->send($kosong)->assertStatus(422)->assertJsonPath('error.code', 'amount_mismatch');

        $this->assertSame('pending', $this->orderRow($order->id)->status);
        $this->assertNull($this->rawUntil('students', $w['student']->id));
        $this->assertSame(['rejected_amount_mismatch', 'rejected_amount_mismatch'], $this->events()->pluck('outcome')->all());
    }

    /** @test */
    public function nominal_inquiry_berbeda_ditolak_permanen_dan_kiriman_ulang_duplicate(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $this->providerPaid($order, 1);
        $payload = $this->payload($order, ['event_id' => 'evt-inq']);

        $res = $this->send($payload)->assertStatus(422);
        $res->assertJsonPath('error.code', 'amount_mismatch');
        $this->assertSame('inquiry_amount', $res->json('error.details.0.reason'));

        $this->assertSame('rejected_inquiry_mismatch', $this->events()->sole()->outcome);
        $this->assertSame('pending', $this->orderRow($order->id)->status);

        $this->send($payload)->assertOk()->assertJsonPath('data.outcome', 'duplicate'); // penolakan permanen: dicatat
    }

    // ---------------------------------------------------------------- inquiry gagal / belum paid (7.1 butir 7c)

    /** @test */
    public function inquiry_gagal_503_tanpa_event_dan_kiriman_ulang_event_yang_sama_diproses_utuh(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $payload = $this->payload($order, ['event_id' => 'evt-retry']);
        FakeGateway::failInquiry();

        $res = $this->send($payload)->assertStatus(503)->assertJsonPath('error.code', 'payment_gateway_error');
        $this->assertSame('inquiry_failed', $res->json('error.details.0.reason'));
        $this->assertCount(0, $this->events());
        $this->assertSame('pending', $this->orderRow($order->id)->status);

        FakeGateway::failInquiry(false);
        $this->providerPaid($order);

        $this->send($payload)->assertOk()->assertJsonPath('data.outcome', 'processed');
        $this->assertSame(1, AuditLog::where('action', 'premium_order_paid')->count());
        $this->assertCount(1, $this->events());
    }

    /** @test */
    public function penyedia_belum_menyatakan_paid_503_tanpa_event_lalu_diproses_utuh_saat_paid(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $payload = $this->payload($order, ['event_id' => 'evt-late']);

        // Transaksi tidak dikenal penyedia / status pending: belum paid.
        $res = $this->send($payload)->assertStatus(503)->assertJsonPath('error.code', 'payment_gateway_error');
        $this->assertSame('inquiry_not_paid', $res->json('error.details.0.reason'));

        FakeGateway::setStatus($order->gateway_order_id, 'pending', 15000);
        $this->send($payload)->assertStatus(503);
        $this->assertCount(0, $this->events());

        $this->providerPaid($order);
        $this->send($payload)->assertOk()->assertJsonPath('data.outcome', 'processed');
        $this->assertCount(1, $this->events());
        $this->assertSame('paid', $this->orderRow($order->id)->status);
    }

    // ---------------------------------------------------------------- failed / expired / pending (butir 6) dan urutan terbalik

    /** @test */
    public function failed_dan_expired_tanpa_nominal_diterapkan_pada_pesanan_pending_C1(): void
    {
        $w = $this->world();
        $a = $this->makeOrder($w['student'], $this->plan('monthly', 30, 15000));
        $b = $this->makeOrder($w['student'], $this->plan('yearly', 365, 150000));

        $failed = ['event_id' => 'e-f', 'gateway_order_id' => $a->gateway_order_id, 'status' => 'failed'];
        $expired = ['event_id' => 'e-x', 'gateway_order_id' => $b->gateway_order_id, 'status' => 'expired'];

        $this->send($failed)->assertOk()->assertJsonPath('data.outcome', 'processed');
        $this->send($expired)->assertOk()->assertJsonPath('data.outcome', 'processed');

        $this->assertSame(['failed', 'gateway_failed'], [$this->orderRow($a->id)->status, $this->orderRow($a->id)->failure_reason]);
        $this->assertSame('expired', $this->orderRow($b->id)->status);

        $events = $this->events();
        $this->assertNull($events[0]->amount_idr);
        $this->assertSame(['processed', 'processed'], $events->pluck('outcome')->all());
        $this->assertNull($this->rawUntil('students', $w['student']->id));
    }

    /** @test */
    public function status_pending_dari_penyedia_ignored_dan_pesanan_tidak_berubah(): void
    {
        $w = $this->world();
        $order = $this->pending($w);

        $this->send($this->payload($order, ['status' => 'pending', 'amount_idr' => null]))->assertOk()->assertJsonPath('data.outcome', 'ignored');

        $this->assertSame('pending', $this->orderRow($order->id)->status);
        $this->assertSame('ignored', $this->events()->sole()->outcome);
    }

    /** @test */
    public function status_asing_dipetakan_adapter_ke_pending_ignored(): void
    {
        $w = $this->world();
        $order = $this->pending($w);

        $this->send($this->payload($order, ['status' => 'chargeback', 'amount_idr' => null]))->assertOk()->assertJsonPath('data.outcome', 'ignored');
        $this->assertSame('pending', $this->orderRow($order->id)->status);
    }

    /** @test */
    public function urutan_terbalik_failed_expired_setelah_paid_tidak_menurunkan_status(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $this->providerPaid($order);
        $this->send($this->payload($order, ['event_id' => 'e-1']))->assertOk();

        foreach (['failed', 'expired', 'pending'] as $i => $status) {
            $this->send(['event_id' => "late-{$i}", 'gateway_order_id' => $order->gateway_order_id, 'status' => $status])
                ->assertOk()->assertJsonPath('data.outcome', 'ignored');
        }

        $this->assertSame('paid', $this->orderRow($order->id)->status);
    }

    /** @test */
    public function failed_untuk_pesanan_yang_sudah_expired_ignored_tidak_berpindah_status_lain(): void
    {
        $w = $this->world();
        $order = $this->makeOrder($w['student'], $this->plan(), 'expired');

        $this->send(['event_id' => 'e-1', 'gateway_order_id' => $order->gateway_order_id, 'status' => 'failed'])
            ->assertOk()->assertJsonPath('data.outcome', 'ignored');

        $this->assertSame('expired', $this->orderRow($order->id)->status);
    }

    /** @test */
    public function paid_setelah_expired_atau_failed_tetap_diaktifkan_karena_uang_sudah_masuk_KP3(): void
    {
        $w = $this->world();
        $expired = $this->makeOrder($w['student'], $this->plan('monthly', 30, 15000), 'expired');
        $failed = $this->makeOrder($w['student'], $this->plan('yearly', 365, 150000), 'failed');
        $this->providerPaid($expired);
        $this->providerPaid($failed);

        $this->send($this->payload($expired, ['event_id' => 'e-1']))->assertOk()->assertJsonPath('data.outcome', 'processed');
        $this->send($this->payload($failed, ['event_id' => 'e-2']))->assertOk()->assertJsonPath('data.outcome', 'processed');

        $this->assertSame('paid', $this->orderRow($expired->id)->status);
        $this->assertSame('paid', $this->orderRow($failed->id)->status);
        // Perpanjangan berurutan: 30 hari dari T, lalu 365 hari dari akhir masa pertama.
        $this->assertSame('2027-01-09 03:00:00', $this->orderRow($failed->id)->activated_from);
        $this->assertSame('2028-01-09 03:00:00', $this->rawUntil('students', $w['student']->id));
    }

    // ---------------------------------------------------------------- perpanjangan (7.2)

    /** @test */
    public function perpanjangan_dari_akhir_masa_lama_bila_masih_aktif_dan_dari_T_bila_lewat(): void
    {
        $w = $this->world();
        $this->setUntil('students', $w['student']->id, $this->t()->addDays(10));
        $a = $this->makeOrder($w['student'], $this->plan('monthly', 30, 15000));
        $this->providerPaid($a);

        $this->send($this->payload($a, ['event_id' => 'e-a']))->assertOk();
        $this->assertSame('2026-12-20 03:00:00', $this->orderRow($a->id)->activated_from);
        $this->assertSame('2027-01-19 03:00:00', $this->orderRow($a->id)->activated_until);

        $other = $this->fxStudent($w['school'], '3002');
        $this->setUntil('students', $other->student->id, $this->t()->subDays(5));
        $b = $this->makeOrder($other->student, $this->plan('yearly', 365, 150000));
        $this->providerPaid($b);

        $this->send($this->payload($b, ['event_id' => 'e-b']))->assertOk();
        $this->assertSame('2026-12-10 03:00:00', $this->orderRow($b->id)->activated_from); // lewat: dari T
    }

    /** @test */
    public function hanya_tingkat_siswa_yang_berubah_kelas_dan_sekolah_tidak_disentuh(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $this->providerPaid($order);

        $this->send($this->payload($order))->assertOk();

        $this->assertNull($this->rawUntil('rombels', $w['rombel']->id));
        $this->assertNull($this->rawUntil('schools', $w['school']->id));
    }

    // ---------------------------------------------------------------- konkurensi dan integritas

    /** @test */
    public function aktivasi_mengunci_pesanan_lalu_siswa_dalam_urutan_tetap(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $this->providerPaid($order);
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            $sql[] = strtolower($q->sql);
        });

        $this->send($this->payload($order))->assertOk();

        $locks = array_values(array_filter($sql, fn ($s) => str_contains($s, 'for update')));
        $this->assertGreaterThanOrEqual(2, count($locks));
        $this->assertStringContainsString('premium_orders', $locks[0]);
        $this->assertStringContainsString('students', $locks[1]);
    }

    /** @test */
    public function bentrok_kunci_unik_saat_menulis_event_dijawab_duplicate_dan_digulung_tanpa_efek(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $this->providerPaid($order);
        $payload = $this->payload($order, ['event_id' => 'evt-race']);

        // Simulasi pemenang balapan: SESUDAH pengecekan duplikat (SELECT), pengirim lain menulis event yang sama.
        $armed = true;
        DB::listen(function ($q) use (&$armed, $order) {
            if ($armed && str_contains(strtolower($q->sql), 'payment_webhook_events') && str_starts_with(strtolower(ltrim($q->sql)), 'select')) {
                $armed = false;
                DB::table('payment_webhook_events')->insert([
                    'gateway' => 'fake', 'event_id' => 'evt-race', 'order_id' => $order->id,
                    'gateway_order_id' => $order->gateway_order_id, 'gateway_status' => 'paid', 'outcome' => 'processed',
                    'received_at' => '2026-12-10 03:00:00', 'created_at' => '2026-12-10 03:00:00', 'updated_at' => '2026-12-10 03:00:00',
                ]);
            }
        });

        $this->send($payload)->assertOk()->assertJsonPath('data.outcome', 'duplicate');

        // Transaksi yang kalah digulung: tidak ada perubahan pesanan, premium, atau audit dari pihak yang kalah.
        $this->assertSame('pending', $this->orderRow($order->id)->status);
        $this->assertNull($this->rawUntil('students', $w['student']->id));
        $this->assertSame(0, AuditLog::where('action', 'premium_order_paid')->count());
        $this->assertCount(1, $this->events());
    }

    // ---------------------------------------------------------------- batas ukuran, payload, FakeGateway, throttle, log

    /** @test */
    public function body_melebihi_batas_400_bad_request_diperiksa_sebelum_verifikasi_tanda_tangan(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        config(['payment.webhook_max_body_bytes' => 200]);
        $raw = json_encode($this->payload($order) + ['pad' => str_repeat('x', 300)]);

        // Tanpa tanda tangan sama sekali: tetap 400 (bukan 401), karena ukuran diperiksa lebih dulu.
        $res = $this->send([], null, [], $raw)->assertStatus(400)->assertJsonPath('error.code', 'bad_request');
        $this->assertSame('payload_too_large', $res->json('error.details.0.reason'));

        $this->assertCount(0, $this->events());
        $this->assertSame('pending', $this->orderRow($order->id)->status);
    }

    /** @test */
    public function payload_bertanda_tangan_sah_tetapi_ditolak_adapter_422_validation_failed_tanpa_baris_event(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $this->providerPaid($order);

        $this->send($this->payload($order, ['amount_idr' => '15000.50']))
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->send($this->payload($order, ['event_id' => str_repeat('e', 101)]))
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->send(['gateway_order_id' => $order->gateway_order_id, 'status' => 'paid'])
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');

        $this->assertCount(0, $this->events());
        $this->assertSame('pending', $this->orderRow($order->id)->status);
    }

    /** @test */
    public function fake_tanpa_flag_atau_tanpa_rahasia_503_fake_disabled_tanpa_efek(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        $this->providerPaid($order);
        $raw = json_encode($this->payload($order));

        foreach ([[false, self::SECRET], [true, ''], [false, '']] as [$enabled, $secret]) {
            $this->payConfig($enabled, $secret);
            $this->providerPaid($order); // payConfig membersihkan cache

            $res = $this->call('POST', '/api/v1/webhooks/payment', [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_FAKE_SIGNATURE' => FakeGateway::signature($raw, self::SECRET),
            ], $raw)->assertStatus(503)->assertJsonPath('error.code', 'payment_gateway_error');

            $this->assertSame('fake_disabled', $res->json('error.details.0.reason'));
        }

        $this->assertCount(0, $this->events());
        $this->assertSame('pending', $this->orderRow($order->id)->status);
        $this->assertNull($this->rawUntil('students', $w['student']->id));
    }

    /** @test */
    public function throttle_per_ip_ke_empat_429_ip_lain_tidak_terpengaruh(): void
    {
        $this->world();
        config(['payment.webhook_throttle_per_minute' => 3]);

        for ($i = 1; $i <= 3; $i++) {
            $this->send([], null, [], '{}')->assertStatus(401);
        }

        $this->send([], null, [], '{}')->assertStatus(429)->assertJsonPath('error.code', 'rate_limit_exceeded');
        $this->send([], null, ['REMOTE_ADDR' => '10.20.30.40'], '{}')->assertStatus(401);
    }

    /** @test */
    public function log_tidak_memuat_payload_tanda_tangan_atau_rahasia(): void
    {
        $w = $this->world();
        $order = $this->pending($w);
        Log::spy();

        $res = $this->send($this->payload($order, ['event_id' => 'evt-rahasia']), 'salah-rahasia-xyz')->assertStatus(401);

        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context = []) {
            $blob = $message . json_encode($context);

            return str_contains($message, 'invalid signature')
                && !str_contains($blob, 'evt-rahasia')
                && !str_contains($blob, 'salah-rahasia-xyz')
                && !str_contains($blob, self::SECRET);
        })->atLeast()->once();

        $this->assertStringNotContainsString(self::SECRET, $res->getContent());
        $this->assertStringNotContainsString('salah-rahasia-xyz', $res->getContent());
    }

    /** @test */
    public function tabel_event_tidak_menyimpan_payload_mentah_atau_data_pribadi(): void
    {
        foreach (DB::getSchemaBuilder()->getColumnListing('payment_webhook_events') as $column) {
            $this->assertDoesNotMatchRegularExpression('/payload|body|raw|signature|secret|email|phone|card|kartu|payer|name/i', $column);
        }
    }
}
