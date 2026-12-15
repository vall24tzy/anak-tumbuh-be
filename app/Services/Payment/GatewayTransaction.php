<?php

namespace App\Services\Payment;

use Carbon\CarbonImmutable;

/** Hasil createTransaction (Contract Payment bagian 11). */
final class GatewayTransaction
{
    public function __construct(
        public readonly string $paymentUrl,
        public readonly ?string $gatewayReference,
        public readonly ?CarbonImmutable $expiresAt,
    ) {}
}
