<?php

namespace App\Http\Resources\Payment;

use Illuminate\Http\Resources\Json\JsonResource;

// FEAT-PAY-001 (Contract Payment 3.1): { id, code, name, duration_days, price_idr, is_active }.
class PremiumPlanResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'            => (int) $this->id,
            'code'          => $this->code,
            'name'          => $this->name,
            'duration_days' => (int) $this->duration_days,
            'price_idr'     => (int) $this->price_idr,
            'is_active'     => (bool) $this->is_active,
        ];
    }
}
