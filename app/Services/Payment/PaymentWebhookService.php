<?php

namespace App\Services\Payment;

use App\Exceptions\ApiException;
use App\Models\PaymentWebhookEvent;
use App\Models\PremiumOrder;
use App\Services\Payment\Exceptions\GatewayUnavailableException;
use App\Services\Payment\Exceptions\InvalidWebhookPayloadException;
use App\Services\Payment\Exceptions\InvalidWebhookSignatureException;
use App\Services\Premium\PremiumResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * FEAT-PAY-002 (Contract Payment 7.1, 7.2, 9; errata DB 1.3; SoT FEAT bagian 9). POST /webhooks/payment.
 *
 * Urutan (aturan inti: baris event ditulis dalam transaksi yang SAMA dengan efek yang dicatatnya):
 *  0. batas ukuran body (400 bad_request, sebelum verifikasi) dan penjaga gateway (503 fake_disabled, tanpa efek);
 *  1. verifikasi tanda tangan di adapter atas BODY MENTAH (401 invalid_signature; tidak ada baris, tidak ada efek);
 *     payload sah tanda tangan tetapi tidak dapat diterima adapter = 422 validation_failed, tanpa baris;
 *  3. duplikat `(gateway, event_id)` = 200 duplicate;
 *  4. pesanan dicari lewat gatewayOrderId DAN gateway yang sama dengan adapter aktif, tanpa mensyaratkan payment_url
 *     (N-1); tidak ada = event `rejected_order_not_found` + 422 order_not_found;
 *  4a. pesanan sudah `paid` = event `ignored`, 200, TANPA inquiry dan tanpa perpanjangan (C-2);
 *  5. status `paid`: nominal webhook wajib ada dan sama (C-1) atau `rejected_amount_mismatch` + 422;
 *  6. `pending` = `ignored`; `failed`/`expired` diterapkan hanya bila pesanan `pending` (satu transaksi dengan event);
 *  7. `paid`: inquiry DI LUAR transaksi: (a) paid + nominal sama lanjut; (b) paid + nominal beda = satu-satunya
 *     penolakan permanen (`rejected_inquiry_mismatch`, 422); (c) gagal / belum paid = 503 TANPA event, supaya
 *     pengiriman ulang penyedia diproses utuh (KP-3: uang masuk selalu diaktifkan);
 *  8. aktivasi lewat PremiumActivationService; event `processed` ditulis di dalam transaksinya (kait $recordEvent).
 * Bentrok kunci unik saat menulis event = duplicate (transaksi yang kalah dibatalkan tanpa efek).
 *
 * Tidak ada payload mentah, tanda tangan, atau rahasia yang disimpan atau dicatat di log (hanya gateway, id event
 * dan id pesanan yang bukan data pribadi).
 */
class PaymentWebhookService
{
    public const DUPLICATE = 'duplicate';

    public function __construct(
        protected PaymentGatewayManager $gateways,
        protected PremiumResolver $resolver,
        protected PremiumActivationService $activation,
    ) {}

    /** 400 bad_request bila ukuran melebihi batas config('payment.webhook_max_body_bytes'). Dipanggil sebelum verifikasi. */
    public function assertBodySize(int $bytes): void
    {
        $max = (int) config('payment.webhook_max_body_bytes', 65536);

        if ($bytes > $max) {
            throw new ApiException('bad_request', 400, 'Body terlalu besar.', [
                ['field' => 'body', 'reason' => 'payload_too_large', 'message' => "Body melebihi {$max} byte."],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $headers
     * @return string  `processed`, `duplicate`, atau `ignored` (respons 200); selain itu ApiException.
     */
    public function handle(string $rawBody, array $headers): string
    {
        $this->assertBodySize(strlen($rawBody));

        $gateway = $this->gateways->gateway(); // 503 tanpa efek bila fake tidak dilayani

        try {
            $event = $gateway->verifyWebhook($rawBody, $headers);
        } catch (InvalidWebhookSignatureException) {
            Log::warning('payment webhook: invalid signature', ['gateway' => $gateway->code()]);

            throw new ApiException('invalid_signature', 401, 'Tanda tangan tidak valid.');
        } catch (InvalidWebhookPayloadException) {
            Log::warning('payment webhook: payload rejected by adapter', ['gateway' => $gateway->code()]);

            throw new ApiException('validation_failed', 422, 'Payload webhook tidak dapat diterima.', [
                ['field' => 'body', 'reason' => 'invalid_payload', 'message' => 'Payload webhook tidak dapat diterima.'],
            ]);
        }

        if (strlen($event->eventId) > 100) {
            throw new ApiException('validation_failed', 422, 'Payload webhook tidak dapat diterima.', [
                ['field' => 'event_id', 'reason' => 'max_length', 'message' => 'event_id terlalu panjang.'],
            ]);
        }

        $code = $gateway->code();
        $t = $this->resolver->now()->setMicrosecond(0);

        if ($this->eventExists($code, $event->eventId)) {
            return self::DUPLICATE;
        }

        $order = PremiumOrder::query()
            ->where('gateway', $code)
            ->where('gateway_order_id', $event->gatewayOrderId)
            ->first();

        if ($order === null) {
            if (!$this->recordStandalone($code, $event, null, PaymentWebhookEvent::OUTCOME_REJECTED_ORDER_NOT_FOUND, $t)) {
                return self::DUPLICATE;
            }

            throw new ApiException('order_not_found', 422, 'Pesanan tidak dikenal.', [
                ['field' => 'gateway_order_id', 'reason' => 'order_not_found', 'message' => 'Pesanan tidak dikenal.'],
            ]);
        }

        if ($order->status === PremiumOrder::STATUS_PAID) {
            // 4a: tanpa inquiry, tanpa perpanjangan.
            return $this->recordStandalone($code, $event, $order, PaymentWebhookEvent::OUTCOME_IGNORED, $t)
                ? PaymentWebhookEvent::OUTCOME_IGNORED
                : self::DUPLICATE;
        }

        if ($event->status === 'paid' && ($event->amountIdr === null || $event->amountIdr !== (int) $order->amount_idr)) {
            if (!$this->recordStandalone($code, $event, $order, PaymentWebhookEvent::OUTCOME_REJECTED_AMOUNT_MISMATCH, $t)) {
                return self::DUPLICATE;
            }

            throw $this->amountMismatch('webhook_amount');
        }

        if ($event->status === 'pending') {
            return $this->recordStandalone($code, $event, $order, PaymentWebhookEvent::OUTCOME_IGNORED, $t)
                ? PaymentWebhookEvent::OUTCOME_IGNORED
                : self::DUPLICATE;
        }

        if ($event->status === 'failed' || $event->status === 'expired') {
            return $this->applyTerminal($code, $event, $order, $t);
        }

        return $this->confirmAndActivate($gateway, $code, $event, $order, $t);
    }

    // ------------------------------------------------------------------ failed / expired

    protected function applyTerminal(string $code, GatewayEvent $event, PremiumOrder $order, CarbonImmutable $t): string
    {
        $outcome = PaymentWebhookEvent::OUTCOME_IGNORED;

        try {
            DB::transaction(function () use ($code, $event, $order, $t, &$outcome) {
                // C-8a: UPDATE bersyarat; perpindahan hanya dari `pending`.
                $affected = PremiumOrder::query()
                    ->whereKey($order->id)
                    ->where('status', PremiumOrder::STATUS_PENDING)
                    ->update($event->status === 'failed'
                        ? ['status' => PremiumOrder::STATUS_FAILED, 'failure_reason' => PremiumOrder::FAILURE_GATEWAY_FAILED]
                        : ['status' => PremiumOrder::STATUS_EXPIRED]);

                $outcome = $affected > 0 ? PaymentWebhookEvent::OUTCOME_PROCESSED : PaymentWebhookEvent::OUTCOME_IGNORED;

                $this->insertEvent($code, $event, $order, $outcome, $t);
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($this->eventExists($code, $event->eventId)) {
                return self::DUPLICATE;
            }

            throw $e;
        }

        return $outcome;
    }

    // ------------------------------------------------------------------ paid

    protected function confirmAndActivate(PaymentGateway $gateway, string $code, GatewayEvent $event, PremiumOrder $order, CarbonImmutable $t): string
    {
        try {
            $inquiry = $gateway->inquire($event->gatewayOrderId); // di luar transaksi
        } catch (GatewayUnavailableException) {
            Log::warning('payment webhook: inquiry failed', ['gateway' => $code, 'order_id' => $order->id]);

            throw $this->inquiryUnavailable('inquiry_failed');
        }

        // Penyedia belum menyatakan paid (jeda propagasi wajar): 503 TANPA event, kiriman ulang diproses utuh.
        // Inquiry `paid` tanpa nominal melanggar kontrak adapter: diperlakukan sebagai inquiry gagal (dicoba ulang).
        if ($inquiry->status !== 'paid') {
            throw $this->inquiryUnavailable('inquiry_not_paid');
        }

        if ($inquiry->amountIdr === null) {
            Log::warning('payment webhook: inquiry paid without amount', ['gateway' => $code, 'order_id' => $order->id]);

            throw $this->inquiryUnavailable('inquiry_failed');
        }

        if ($inquiry->amountIdr !== (int) $order->amount_idr) {
            if (!$this->recordStandalone($code, $event, $order, PaymentWebhookEvent::OUTCOME_REJECTED_INQUIRY_MISMATCH, $t)) {
                return self::DUPLICATE;
            }

            throw $this->amountMismatch('inquiry_amount');
        }

        $recordEvent = function (PremiumOrder $locked, CarbonImmutable $at) use ($code, $event): void {
            $this->insertEvent($code, $event, $locked, PaymentWebhookEvent::OUTCOME_PROCESSED, $at);
        };

        try {
            $result = $this->activation->activate($order->id, $recordEvent);
        } catch (UniqueConstraintViolationException $e) {
            // Dua pengiriman event yang sama bersamaan: yang kalah dibatalkan tanpa efek (transaksi digulung).
            if ($this->eventExists($code, $event->eventId)) {
                return self::DUPLICATE;
            }

            throw $e;
        }

        // Sudah `paid` di dalam kunci (balapan dua event berbeda): tidak ada efek dan tidak ada baris event.
        return $result->activated() ? PaymentWebhookEvent::OUTCOME_PROCESSED : self::DUPLICATE;
    }

    // ------------------------------------------------------------------ pencatatan event

    protected function eventExists(string $gateway, string $eventId): bool
    {
        return PaymentWebhookEvent::query()->where('gateway', $gateway)->where('event_id', $eventId)->exists();
    }

    /** Menulis satu baris event dalam transaksinya sendiri. false = bentrok kunci unik (duplikat). */
    protected function recordStandalone(string $gateway, GatewayEvent $event, ?PremiumOrder $order, string $outcome, CarbonImmutable $t): bool
    {
        try {
            DB::transaction(fn () => $this->insertEvent($gateway, $event, $order, $outcome, $t));

            return true;
        } catch (UniqueConstraintViolationException $e) {
            if ($this->eventExists($gateway, $event->eventId)) {
                return false;
            }

            throw $e;
        }
    }

    protected function insertEvent(string $gateway, GatewayEvent $event, ?PremiumOrder $order, string $outcome, CarbonImmutable $t): void
    {
        PaymentWebhookEvent::create([
            'gateway'          => $gateway,
            'event_id'         => $event->eventId,
            'order_id'         => $order?->id,
            'gateway_order_id' => mb_substr($event->gatewayOrderId, 0, 64),
            'gateway_status'   => $event->status,
            'amount_idr'       => $event->amountIdr,
            'outcome'          => $outcome,
            'occurred_at'      => $event->occurredAt ? PremiumResolver::toDb($event->occurredAt) : null,
            'received_at'      => PremiumResolver::toDb($t),
        ]);
    }

    // ------------------------------------------------------------------ galat

    protected function amountMismatch(string $reason): ApiException
    {
        return new ApiException('amount_mismatch', 422, 'Nominal tidak cocok dengan pesanan.', [
            ['field' => 'amount_idr', 'reason' => $reason, 'message' => 'Nominal tidak cocok dengan pesanan.'],
        ]);
    }

    protected function inquiryUnavailable(string $reason): ApiException
    {
        return new ApiException('payment_gateway_error', 503, 'Penyedia belum mengonfirmasi pembayaran. Coba lagi.', [
            ['field' => 'gateway', 'reason' => $reason, 'message' => 'Penyedia belum mengonfirmasi pembayaran.'],
        ]);
    }
}
