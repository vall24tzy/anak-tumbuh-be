<?php

namespace App\Services\Payment;

use App\Models\PremiumOrder;

/** Hasil PremiumActivationService::activate(). outcome: `processed` (premium diperpanjang) atau `duplicate` (tanpa efek). */
final class ActivationResult
{
    public const PROCESSED = 'processed';
    public const DUPLICATE = 'duplicate';

    public function __construct(
        public readonly string $outcome,
        public readonly ?PremiumOrder $order,
    ) {}

    public function activated(): bool
    {
        return $this->outcome === self::PROCESSED;
    }
}
