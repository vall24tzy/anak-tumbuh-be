<?php

namespace App\Http\Resources\Payment;

use App\Models\PremiumOrder;
use App\Services\Premium\PremiumResolver;
use Illuminate\Http\Resources\Json\JsonResource;

// FEAT-PAY-001 (Contract Payment bagian 4, tabel representasi pesanan). Dua bentuk menurut role pemanggil:
// Student: tanpa activated_from, student, gateway, gateway_order_id, gateway_reference (siswa tidak melihat rujukan
// penyedia). Super Admin: semuanya. `payment_url` terisi HANYA bila status efektif `pending`. Status `pending` yang
// sudah lewat expires_at ditampilkan `expired` (bagian 6) walau baris belum sempat ditandai.
class PremiumOrderResource extends JsonResource
{
    public function toArray($request): array
    {
        $order = $this->resource;
        $status = $this->effectiveStatus($order);

        $data = [
            'id'              => (int) $order->id,
            'plan'            => ['id' => (int) $order->plan_id, 'code' => $order->plan_code, 'name' => $order->plan_name],
            'duration_days'   => (int) $order->duration_days,
            'amount_idr'      => (int) $order->amount_idr,
            'status'          => $status,
            'payment_url'     => $status === PremiumOrder::STATUS_PENDING ? $order->payment_url : null,
            'created_at'      => $this->iso($order, 'created_at'),
            'expires_at'      => $this->iso($order, 'expires_at'),
            'paid_at'         => $this->iso($order, 'paid_at'),
            'activated_until' => $this->iso($order, 'activated_until'),
        ];

        if (auth('api')->user()?->role !== 'super_admin') {
            return $data;
        }

        $student = $order->relationLoaded('student') ? $order->student : null;

        return $data + [
            'activated_from'    => $this->iso($order, 'activated_from'),
            'student'           => $student ? [
                'id'     => (int) $student->id,
                'name'   => $student->fullname,
                'nisn'   => $student->nisn,
                'school' => $student->school ? ['id' => (int) $student->school->id, 'name' => $student->school->name] : null,
            ] : null,
            'gateway'           => $order->gateway,
            'gateway_order_id'  => $order->gateway_order_id,
            'gateway_reference' => $order->gateway_reference,
        ];
    }

    private function iso(PremiumOrder $order, string $column): ?string
    {
        return PremiumResolver::isoFromDb($order->getRawOriginal($column));
    }

    private function effectiveStatus(PremiumOrder $order): string
    {
        if ($order->status !== PremiumOrder::STATUS_PENDING) {
            return $order->status;
        }

        $expires = PremiumResolver::parseUtc($order->getRawOriginal('expires_at'));

        return ($expires !== null && $expires->lessThanOrEqualTo(app(PremiumResolver::class)->now()))
            ? PremiumOrder::STATUS_EXPIRED
            : PremiumOrder::STATUS_PENDING;
    }
}
