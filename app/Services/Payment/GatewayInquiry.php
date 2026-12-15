<?php

namespace App\Services\Payment;

/** Hasil inquire (Contract Payment bagian 11). Status: paid, failed, expired, atau pending. */
final class GatewayInquiry
{
    public function __construct(
        public readonly string $status,
        public readonly ?int $amountIdr,
        public readonly ?string $gatewayReference,
    ) {}
}
