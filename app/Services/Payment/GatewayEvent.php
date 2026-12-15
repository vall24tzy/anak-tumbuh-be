<?php

namespace App\Services\Payment;

use Carbon\CarbonImmutable;

/**
 * Objek netral hasil verifyWebhook (Contract Payment 7.1 butir 2). `amountIdr` boleh kosong untuk status selain
 * `paid` (C-1). Status penyedia di luar empat nilai dipetakan adapter ke `pending` (C-4).
 */
final class GatewayEvent
{
    public function __construct(
        public readonly string $eventId,
        public readonly string $gatewayOrderId,
        public readonly string $status,
        public readonly ?int $amountIdr,
        public readonly ?CarbonImmutable $occurredAt,
        public readonly ?string $gatewayReference,
    ) {}
}
