<?php

namespace App\Services\Payment;

use App\Services\Payment\Exceptions\GatewayRejectedException;
use App\Services\Payment\Exceptions\GatewayUnavailableException;
use App\Services\Payment\Exceptions\InvalidWebhookPayloadException;
use App\Services\Payment\Exceptions\InvalidWebhookSignatureException;
use Carbon\CarbonImmutable;

/**
 * FEAT-PAY-001 (Contract Payment bagian 11): antarmuka netral terhadap penyedia. FakeGateway dan adapter nyata
 * (FEAT-PAY-004) lolos test kontrak yang sama. Semua yang spesifik penyedia berada di balik antarmuka ini.
 *
 * Klasifikasi kegagalan createTransaction (kewajiban adapter):
 *  - GatewayRejectedException   : 4xx VALIDASI atas transaksi itu (mis. nominal di bawah minimum) = penolakan permanen.
 *  - GatewayUnavailableException: timeout, 5xx, jaringan, serta 401, 403, 429 dari penyedia = sementara.
 * createTransaction WAJIB idempoten per gatewayOrderId: pemanggilan ulang mengembalikan transaksi dan URL yang sama.
 */
interface PaymentGateway
{
    /** Kode penyedia; disimpan pada premium_orders.gateway. */
    public function code(): string;

    /**
     * @throws GatewayRejectedException
     * @throws GatewayUnavailableException
     */
    public function createTransaction(
        string $gatewayOrderId,
        int $amountIdr,
        CarbonImmutable $expiresAt,
        string $description,
        ?string $returnUrl
    ): GatewayTransaction;

    /**
     * Verifikasi memakai BODY MENTAH dan perbandingan waktu-konstan, sebelum menulis apa pun (dipakai FEAT-PAY-002).
     *
     * @param  array<string, mixed>  $headers
     * @throws InvalidWebhookSignatureException
     * @throws InvalidWebhookPayloadException
     */
    public function verifyWebhook(string $rawBody, array $headers): GatewayEvent;

    /**
     * Status langsung dari penyedia.
     *
     * @throws GatewayUnavailableException
     */
    public function inquire(string $gatewayOrderId): GatewayInquiry;
}
