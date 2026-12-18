<?php

namespace App\Services\Payment;

use App\Services\Payment\Exceptions\GatewayRejectedException;
use App\Services\Payment\Exceptions\GatewayUnavailableException;
use App\Services\Payment\Exceptions\InvalidWebhookPayloadException;
use App\Services\Payment\Exceptions\InvalidWebhookSignatureException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * FEAT-PAY-004 tahap 1: adapter Midtrans (Snap) di balik PaymentGateway. Sumber detail penyedia: lampiran
 * MIDTRANS-referensi-ringkas-16Des2026.md (disebut "lampiran bagian N" di bawah); yang bukan dari lampiran ditandai
 * PERLU DIVERIFIKASI dan dicatat di docs/team-log/FEAT-PAY-004.md.
 *
 * - Membuat transaksi: Snap, `POST {app host}/snap/v1/transactions` (lampiran bagian 1). Halaman bayar milik Midtrans
 *   (`redirect_url` menjadi payment_url).
 * - Cek status: `GET {api host}/v2/{order_id}/status`; host BERBEDA dari host Snap (lampiran bagian 4).
 * - Webhook: tanda tangan SHA512(order_id + status_code + gross_amount + Signature Secret Key) atas string mentah
 *   (lampiran bagian 2). Signature Secret Key TERPISAH dari Server Key sejak 28 Okt 2026; kunci lama dan baru diterima
 *   bersamaan selama rotasi.
 *
 * Tidak ada kunci, tanda tangan, atau isi respons penyedia yang masuk ke pesan galat atau log.
 */
class MidtransGateway implements PaymentGateway
{
    public const CODE = 'midtrans';

    private const SNAP_HOSTS = [
        'sandbox'    => 'https://app.sandbox.midtrans.com',
        'production' => 'https://app.midtrans.com',
    ];

    private const API_HOSTS = [
        'sandbox'    => 'https://api.sandbox.midtrans.com',
        'production' => 'https://api.midtrans.com',
    ];

    private const ORDER_ID_MAX = 50;
    private const ORDER_ID_PATTERN = '/^[A-Za-z0-9\-_~.]+$/';

    // Lampiran bagian 1: expiry minimum 5 menit, maksimum 7 hari.
    private const MIN_EXPIRY_MINUTES = 5;
    private const MAX_EXPIRY_MINUTES = 10080;

    public function code(): string
    {
        return self::CODE;
    }

    /** Lingkungan valid: `sandbox` atau `production`. */
    public static function isValidEnvironment(mixed $env): bool
    {
        return is_string($env) && isset(self::SNAP_HOSTS[$env]);
    }

    // ------------------------------------------------------------------ createTransaction

    public function createTransaction(
        string $gatewayOrderId,
        int $amountIdr,
        CarbonImmutable $expiresAt,
        string $description,
        ?string $returnUrl
    ): GatewayTransaction {
        // Penolakan permanen tanpa memanggil jaringan: order_id dan nominal tidak mungkin diterima penyedia.
        if (strlen($gatewayOrderId) > self::ORDER_ID_MAX || preg_match(self::ORDER_ID_PATTERN, $gatewayOrderId) !== 1) {
            throw new GatewayRejectedException('Midtrans: order_id tidak memenuhi syarat (maks 50 karakter; huruf, angka, - _ ~ .).');
        }

        if ($amountIdr <= 0) {
            throw new GatewayRejectedException('Midtrans: nominal harus lebih dari nol.');
        }

        $body = [
            'transaction_details' => ['order_id' => $gatewayOrderId, 'gross_amount' => $amountIdr],
            // Lampiran bagian 1: `expiry` {unit, duration}; start_time tidak dikirim (format tidak ada di lampiran).
            'expiry' => ['unit' => 'minute', 'duration' => $this->expiryMinutes($expiresAt)],
        ];

        if ($returnUrl !== null && $returnUrl !== '') {
            $body['callbacks'] = ['finish' => $returnUrl];
        }

        // `description` sengaja tidak dikirim: nama field-nya tidak ada di lampiran (item_details.name hanya dari ingatan).

        try {
            $response = $this->request()->post($this->snapHost() . '/snap/v1/transactions', $body);
        } catch (ConnectionException) {
            Log::warning('midtrans: create transaction connection failure', ['order_id' => $gatewayOrderId]);

            throw new GatewayUnavailableException('Midtrans: penyedia tidak dapat dihubungi.');
        }

        if (!$response->successful()) {
            $this->throwCreateFailure($response, $gatewayOrderId);
        }

        $url = $response->json('redirect_url');

        if (!is_string($url) || !str_starts_with($url, 'https://')) {
            Log::warning('midtrans: create transaction response without redirect_url', ['order_id' => $gatewayOrderId]);

            throw new GatewayUnavailableException('Midtrans: respons transaksi tidak lengkap.');
        }

        // Token Snap tidak disimpan sebagai gatewayReference (sama sensitifnya dengan URL); referensi transaksi baru
        // diketahui dari notifikasi (transaction_id).
        return new GatewayTransaction($url, null, $expiresAt);
    }

    // ------------------------------------------------------------------ verifyWebhook

    public function verifyWebhook(string $rawBody, array $headers): GatewayEvent
    {
        $keys = $this->signatureKeys();

        if ($keys === []) {
            throw new InvalidWebhookSignatureException('Midtrans: kunci tanda tangan kosong, semua event ditolak.');
        }

        // Tanda tangan ada DI DALAM body, jadi body harus diurai lebih dulu. Body yang tidak dapat diurai atau tidak
        // memuat bahan tanda tangan tidak dapat diautentikasi = tanda tangan tidak valid.
        $payload = json_decode($rawBody, true);

        if (!is_array($payload)) {
            throw new InvalidWebhookSignatureException('Midtrans: body bukan JSON objek.');
        }

        $orderId = $payload['order_id'] ?? null;
        $statusCode = $payload['status_code'] ?? null;
        $gross = $payload['gross_amount'] ?? null;
        $provided = $payload['signature_key'] ?? null;

        if (is_int($statusCode)) {
            $statusCode = (string) $statusCode;
        }

        // gross_amount WAJIB string persis seperti dikirim (mis. "10000.00"); angka JSON kehilangan bentuk aslinya.
        if (!is_string($orderId) || $orderId === '' || !is_string($statusCode) || $statusCode === ''
            || !is_string($gross) || $gross === '' || !is_string($provided) || $provided === '') {
            throw new InvalidWebhookSignatureException('Midtrans: bahan tanda tangan tidak lengkap.');
        }

        $valid = false;
        $provided = strtolower($provided);
        foreach ($keys as $key) {
            // Semua kunci dicoba tanpa berhenti lebih awal; perbandingan waktu-konstan.
            if (hash_equals(hash('sha512', $orderId . $statusCode . $gross . $key), $provided)) {
                $valid = true;
            }
        }

        if (!$valid) {
            throw new InvalidWebhookSignatureException('Midtrans: tanda tangan tidak valid.');
        }

        // ---- Mulai di sini payload sudah terautentikasi.
        $transactionStatus = $payload['transaction_status'] ?? null;

        if (!is_string($transactionStatus) || $transactionStatus === '') {
            throw new InvalidWebhookPayloadException('Midtrans: transaction_status kosong.');
        }

        $amount = $this->parseAmount($gross);

        if ($amount === false) {
            throw new InvalidWebhookPayloadException('Midtrans: gross_amount harus bilangan bulat rupiah.');
        }

        $transactionId = isset($payload['transaction_id']) && is_string($payload['transaction_id']) ? $payload['transaction_id'] : null;
        $fraud = isset($payload['fraud_status']) && is_string($payload['fraud_status']) ? $payload['fraud_status'] : null;

        $status = $this->mapStatus($transactionStatus, $statusCode, $fraud);

        // Midtrans tidak mengirim id event. Kunci dedup (gateway, event_id) dibentuk dari bagian yang sama pada
        // pengiriman ulang: order, transaksi, status, kode status, fraud. Perubahan status = event baru (keputusan teknis).
        $eventId = 'mt-' . hash('sha256', implode('|', [$orderId, $transactionId ?? '', $transactionStatus, $statusCode, $fraud ?? '']));

        // occurredAt sengaja null: zona waktu `transaction_time` tidak ada di lampiran dan tidak dipakai logika mana pun.
        return new GatewayEvent($eventId, $orderId, $status, $amount, null, $transactionId);
    }

    // ------------------------------------------------------------------ inquire

    public function inquire(string $gatewayOrderId): GatewayInquiry
    {
        try {
            $response = $this->request()->get($this->apiHost() . '/v2/' . rawurlencode($gatewayOrderId) . '/status');
        } catch (ConnectionException) {
            Log::warning('midtrans: inquire connection failure', ['order_id' => $gatewayOrderId]);

            throw new GatewayUnavailableException('Midtrans: penyedia tidak dapat dihubungi.');
        }

        // Lampiran bagian 4: transaksi Snap yang metodenya belum dipilih pelanggan bisa dijawab 404 / "Payment not found".
        // Itu BUKAN galat: masih menunggu pelanggan. Bentuk persisnya (HTTP 404 atau status_code di body) PERLU DIVERIFIKASI
        // di sandbox, jadi keduanya ditangani.
        if ($response->status() === 404) {
            return new GatewayInquiry('pending', null, null);
        }

        if (!$response->successful()) {
            Log::warning('midtrans: inquire failed', ['order_id' => $gatewayOrderId, 'http_status' => $response->status()]);

            throw new GatewayUnavailableException('Midtrans: pengecekan status gagal.');
        }

        $data = $response->json();

        if (!is_array($data)) {
            throw new GatewayUnavailableException('Midtrans: respons status tidak dapat dibaca.');
        }

        $code = $data['status_code'] ?? null;
        $message = is_string($data['status_message'] ?? null) ? $data['status_message'] : '';

        if ((string) $code === '404' || stripos($message, 'payment not found') !== false) {
            return new GatewayInquiry('pending', null, null);
        }

        $transactionStatus = $data['transaction_status'] ?? null;

        if (!is_string($transactionStatus) || $transactionStatus === '') {
            throw new GatewayUnavailableException('Midtrans: respons status tanpa transaction_status.');
        }

        $fraud = isset($data['fraud_status']) && is_string($data['fraud_status']) ? $data['fraud_status'] : null;
        $status = $this->mapStatus($transactionStatus, $code === null ? '' : (string) $code, $fraud);

        $amount = is_string($data['gross_amount'] ?? null) ? $this->parseAmount($data['gross_amount']) : null;
        $reference = isset($data['transaction_id']) && is_string($data['transaction_id']) ? $data['transaction_id'] : null;

        return new GatewayInquiry($status, $amount === false ? null : $amount, $reference);
    }

    // ------------------------------------------------------------------ pemetaan status

    /**
     * Lampiran bagian 5 (pemetaan rekomendasi) dan bagian 2 (kondisi sukses: status_code 200, fraud_status accept, dan
     * settlement/capture). Keputusan teknis konservatif: `paid` hanya bila status_code = 200 dan fraud_status `accept`
     * (untuk `capture`/kartu wajib; untuk `settlement` boleh kosong). Yang meragukan menjadi `pending` (C-4), bukan `paid`.
     * Status di luar daftar (authorize, refund, partial_refund, tidak dikenal) = pending.
     */
    private function mapStatus(string $transactionStatus, string $statusCode, ?string $fraudStatus): string
    {
        $fraud = $fraudStatus === null ? null : strtolower($fraudStatus);

        switch (strtolower($transactionStatus)) {
            case 'settlement':
            case 'capture':
                if ($fraud === 'deny') {
                    return 'failed';
                }

                // `capture` khusus kartu (lampiran bagian 5): fraud_status WAJIB `accept` (keputusan Pemilik 16 Des 2026,
                // jawaban 15). `settlement` tanpa fraud_status tetap sah (QRIS, VA, e-wallet tidak terbukti memuatnya).
                $fraudOk = $fraud === 'accept' || ($fraud === null && strtolower($transactionStatus) !== 'capture');

                return ($statusCode === '200' && $fraudOk) ? 'paid' : 'pending';
            case 'expire':
                return 'expired';
            case 'cancel':
            case 'deny':
            case 'failure':
                return 'failed';
            default:
                return 'pending';
        }
    }

    /** Bilangan bulat rupiah dari "10000" atau "10000.00" (pecahan nol). Selain itu false: tidak dibulatkan (C-4). */
    private function parseAmount(string $gross): int|false
    {
        if (preg_match('/^(\d{1,15})(?:\.0+)?$/', $gross, $m) !== 1) {
            return false;
        }

        return (int) $m[1];
    }

    // ------------------------------------------------------------------ util

    private function throwCreateFailure(Response $response, string $gatewayOrderId): never
    {
        $http = $response->status();

        // Hanya kode status yang dicatat; isi respons tidak (bisa memuat data transaksi).
        Log::warning('midtrans: create transaction failed', ['order_id' => $gatewayOrderId, 'http_status' => $http]);

        // Klasifikasi interface: 401/403/429 (dan 408) = sementara; 4xx validasi lain = penolakan permanen; 5xx = sementara.
        if (in_array($http, [401, 403, 408, 429], true) || $http >= 500 || $http < 400) {
            throw new GatewayUnavailableException('Midtrans: penyedia menolak sementara (HTTP ' . $http . ').');
        }

        throw new GatewayRejectedException('Midtrans: transaksi ditolak penyedia (HTTP ' . $http . ').');
    }

    private function expiryMinutes(CarbonImmutable $expiresAt): int
    {
        $seconds = $expiresAt->getTimestamp() - CarbonImmutable::now()->getTimestamp();
        $minutes = (int) ceil($seconds / 60);

        return max(self::MIN_EXPIRY_MINUTES, min(self::MAX_EXPIRY_MINUTES, $minutes));
    }

    private function request(): \Illuminate\Http\Client\PendingRequest
    {
        $key = config('payment.midtrans.server_key');

        if (!is_string($key) || $key === '') {
            throw new GatewayUnavailableException('Midtrans: kunci server belum dikonfigurasi.');
        }

        $timeout = max(1, (int) config('payment.gateway_timeout_seconds', 3));

        // Authorization: Basic base64("SERVER_KEY:") (lampiran bagian 1; titik dua di akhir wajib).
        return Http::withBasicAuth($key, '')
            ->acceptJson()
            ->asJson()
            ->connectTimeout($timeout)
            ->timeout($timeout);
    }

    /** @return list<string> kunci tanda tangan sekarang lalu (bila ada) yang sebelumnya. */
    private function signatureKeys(): array
    {
        $keys = [];
        foreach (['signature_key', 'signature_key_previous'] as $name) {
            $value = config('payment.midtrans.' . $name);
            if (is_string($value) && $value !== '') {
                $keys[] = $value;
            }
        }

        return $keys;
    }

    private function environment(): string
    {
        $env = config('payment.midtrans.environment');

        return self::isValidEnvironment($env) ? $env : 'sandbox';
    }

    private function snapHost(): string
    {
        return self::SNAP_HOSTS[$this->environment()];
    }

    private function apiHost(): string
    {
        return self::API_HOSTS[$this->environment()];
    }
}
