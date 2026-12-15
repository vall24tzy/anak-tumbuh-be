<?php

namespace App\Services\Payment;

use App\Services\Payment\Exceptions\GatewayRejectedException;
use App\Services\Payment\Exceptions\GatewayUnavailableException;
use App\Services\Payment\Exceptions\InvalidWebhookPayloadException;
use App\Services\Payment\Exceptions\InvalidWebhookSignatureException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * FEAT-PAY-001: penyedia palsu untuk test dan integrasi FE di Preview (tanpa jaringan, tanpa data kartu).
 *
 * HANYA dilayani lewat PaymentGatewayManager bila PAYMENT_GATEWAY=fake DAN PAYMENT_FAKE_ENABLED=true DAN
 * PAYMENT_FAKE_WEBHOOK_SECRET terisi (SoT FEAT bagian 9; Contract Payment bagian 10). Kelas ini sendiri tidak
 * memeriksa flag; penjaganya di manager.
 *
 * Status transaksi disimpan di Cache (bukan properti objek) supaya `inquire` konsisten antar-request di Preview.
 * Di test, cache `array` (phpunit.xml) sehingga keadaan terbuang per test.
 *
 * Kendali untuk test: failNextCreate(), failInquiry(), setStatus(). Webhook bertanda tangan HMAC-SHA256 atas body
 * mentah (header `X-Fake-Signature`, hash_equals), rahasia dari PAYMENT_FAKE_WEBHOOK_SECRET; rahasia kosong menolak
 * semua event.
 */
class FakeGateway implements PaymentGateway
{
    public const CODE = 'fake';
    public const SIGNATURE_HEADER = 'x-fake-signature';

    private const TX = 'payment.fake.tx.';
    private const INDEX = 'payment.fake.index';
    private const CALLS = 'payment.fake.create_calls';
    private const FAIL_QUEUE = 'payment.fake.fail_create';
    private const INQUIRY_FAILS = 'payment.fake.inquiry_fails';

    private const STATUSES = ['paid', 'failed', 'expired', 'pending'];

    public function code(): string
    {
        return self::CODE;
    }

    public function createTransaction(
        string $gatewayOrderId,
        int $amountIdr,
        CarbonImmutable $expiresAt,
        string $description,
        ?string $returnUrl
    ): GatewayTransaction {
        Cache::forever(self::CALLS, (int) Cache::get(self::CALLS, 0) + 1);

        $failure = $this->popFailure();

        if ($failure === 'rejected') {
            throw new GatewayRejectedException('Fake: transaksi ditolak penyedia (4xx validasi).');
        }

        if ($failure === 'temporary') {
            throw new GatewayUnavailableException('Fake: penyedia tidak dapat dihubungi.');
        }

        // Idempoten per gatewayOrderId: transaksi yang sudah ada dikembalikan apa adanya.
        $tx = Cache::get(self::TX . $gatewayOrderId);

        if ($tx === null) {
            $tx = [
                'url'       => 'https://fake-pay.test/checkout/' . Str::lower(Str::random(16)),
                'reference' => 'FAKE-' . Str::upper(Str::random(10)),
                'amount'    => $amountIdr,
                'status'    => 'pending',
            ];
            Cache::forever(self::TX . $gatewayOrderId, $tx);

            $index = (array) Cache::get(self::INDEX, []);
            $index[] = $gatewayOrderId;
            Cache::forever(self::INDEX, $index);
        }

        // Transaksi SUDAH dibuat di penyedia tetapi jawabannya hilang (batas waktu): pemanggilan ulang harus
        // mendapatkan transaksi yang sama, bukan yang kedua.
        if ($failure === 'temporary_created') {
            throw new GatewayUnavailableException('Fake: jawaban penyedia hilang setelah transaksi dibuat.');
        }

        return new GatewayTransaction($tx['url'], $tx['reference'], $expiresAt);
    }

    public function verifyWebhook(string $rawBody, array $headers): GatewayEvent
    {
        $secret = config('payment.fake.webhook_secret');

        if (!is_string($secret) || $secret === '') {
            throw new InvalidWebhookSignatureException('Fake: rahasia webhook kosong, semua event ditolak.');
        }

        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower((string) $name)] = is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
        }

        $provided = $normalized[self::SIGNATURE_HEADER] ?? '';

        if ($provided === '' || !hash_equals(self::signature($rawBody, $secret), $provided)) {
            throw new InvalidWebhookSignatureException('Fake: tanda tangan tidak valid.');
        }

        $payload = json_decode($rawBody, true);

        if (!is_array($payload)) {
            throw new InvalidWebhookPayloadException('Fake: body bukan JSON objek.');
        }

        $eventId = $payload['event_id'] ?? null;
        $orderId = $payload['gateway_order_id'] ?? null;

        if (!is_string($eventId) || $eventId === '' || !is_string($orderId) || $orderId === '') {
            throw new InvalidWebhookPayloadException('Fake: event_id atau gateway_order_id kosong.');
        }

        // C-4: status di luar empat nilai (refund, chargeback, tidak dikenal) dipetakan ke `pending`.
        $status = is_string($payload['status'] ?? null) ? strtolower($payload['status']) : 'pending';
        $status = in_array($status, self::STATUSES, true) ? $status : 'pending';

        // C-4: nominal HARUS bilangan bulat (integer JSON atau string digit); selain itu ditolak, tidak dibulatkan.
        $amount = null;
        if (array_key_exists('amount_idr', $payload) && $payload['amount_idr'] !== null) {
            $raw = $payload['amount_idr'];
            if (is_int($raw)) {
                $amount = $raw;
            } elseif (is_string($raw) && ctype_digit($raw)) {
                $amount = (int) $raw;
            } else {
                throw new InvalidWebhookPayloadException('Fake: amount_idr harus bilangan bulat.');
            }
        }

        $occurredAt = null;
        if (isset($payload['occurred_at']) && is_string($payload['occurred_at'])) {
            try {
                $occurredAt = CarbonImmutable::parse($payload['occurred_at'])->utc()->setMicrosecond(0);
            } catch (Throwable) {
                throw new InvalidWebhookPayloadException('Fake: occurred_at tidak valid.');
            }
        }

        $reference = isset($payload['reference']) && is_string($payload['reference']) ? $payload['reference'] : null;

        return new GatewayEvent($eventId, $orderId, $status, $amount, $occurredAt, $reference);
    }

    public function inquire(string $gatewayOrderId): GatewayInquiry
    {
        if (Cache::get(self::INQUIRY_FAILS, false)) {
            throw new GatewayUnavailableException('Fake: inquiry gagal.');
        }

        $tx = Cache::get(self::TX . $gatewayOrderId);

        if ($tx === null) {
            // Penyedia tidak mengenal transaksi: bukan `paid` (Contract 7.1 butir 7c).
            return new GatewayInquiry('pending', null, null);
        }

        return new GatewayInquiry($tx['status'], $tx['inquiry_amount'] ?? $tx['amount'], $tx['reference']);
    }

    // ------------------------------------------------------------------ kendali untuk test / Preview

    public static function signature(string $rawBody, string $secret): string
    {
        return hash_hmac('sha256', $rawBody, $secret);
    }

    /** Antrikan satu kegagalan createTransaction berikutnya: `temporary`, `temporary_created`, atau `rejected`. */
    public static function failNextCreate(string $kind): void
    {
        $queue = (array) Cache::get(self::FAIL_QUEUE, []);
        $queue[] = $kind;
        Cache::forever(self::FAIL_QUEUE, $queue);
    }

    public static function failInquiry(bool $fails = true): void
    {
        Cache::forever(self::INQUIRY_FAILS, $fails);
    }

    /** Ubah status transaksi di sisi "penyedia"; $inquiryAmount menimpa nominal yang dilaporkan inquire(). */
    public static function setStatus(string $gatewayOrderId, string $status, ?int $inquiryAmount = null): void
    {
        $tx = Cache::get(self::TX . $gatewayOrderId) ?? [
            'url' => 'https://fake-pay.test/checkout/' . Str::lower(Str::random(16)),
            'reference' => 'FAKE-' . Str::upper(Str::random(10)),
            'amount' => $inquiryAmount ?? 0,
        ];
        $tx['status'] = $status;
        if ($inquiryAmount !== null) {
            $tx['inquiry_amount'] = $inquiryAmount;
        }
        Cache::forever(self::TX . $gatewayOrderId, $tx);
    }

    /** Jumlah transaksi UNIK yang dibuat di "penyedia". */
    public static function transactionCount(): int
    {
        return count((array) Cache::get(self::INDEX, []));
    }

    /** Jumlah pemanggilan createTransaction (termasuk yang gagal). */
    public static function createCalls(): int
    {
        return (int) Cache::get(self::CALLS, 0);
    }

    private function popFailure(): ?string
    {
        $queue = (array) Cache::get(self::FAIL_QUEUE, []);

        if ($queue === []) {
            return null;
        }

        $kind = array_shift($queue);
        Cache::forever(self::FAIL_QUEUE, $queue);

        return $kind;
    }
}
