<?php

namespace Tests\Concerns;

use App\Models\PremiumOrder;
use App\Models\PremiumPlan;
use App\Models\Student;
use App\Models\User;
use App\Services\Premium\PremiumResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Fixture bersama test FEAT-PAY-001. Dipakai bersama PremiumTestHelpers (waktu dibekukan pada FROZEN_NOW, world(), api()).
 */
trait PaymentTestHelpers
{
    protected function payConfig(bool $enabled = true, string $secret = 'test-secret'): void
    {
        config([
            'payment.gateway'              => 'fake',
            'payment.fake.enabled'         => $enabled,
            'payment.fake.webhook_secret'  => $secret,
            'payment.order_ttl_minutes'    => 1440,
            'payment.return_url'           => null,
        ]);

        Cache::flush(); // keadaan FakeGateway dan limiter mulai bersih
    }

    protected function plan(string $code = 'monthly', int $days = 30, int $price = 15000, bool $active = true): PremiumPlan
    {
        return PremiumPlan::create([
            'code'          => $code,
            'name'          => 'Paket ' . $code,
            'duration_days' => $days,
            'price_idr'     => $price,
            'is_active'     => $active,
        ]);
    }

    /** Pesanan langsung di database (tanpa gateway). */
    protected function makeOrder(Student $student, PremiumPlan $plan, string $status = 'pending', ?string $expiresAt = null): PremiumOrder
    {
        $order = PremiumOrder::create([
            'student_id'       => $student->id,
            'plan_id'          => $plan->id,
            'plan_code'        => $plan->code,
            'plan_name'        => $plan->name,
            'duration_days'    => $plan->duration_days,
            'amount_idr'       => $plan->price_idr,
            'status'           => $status,
            'gateway'          => 'fake',
            'gateway_order_id' => 'ATP-T-' . Str::lower(Str::random(10)),
            'expires_at'       => $expiresAt ?? PremiumResolver::toDb($this->t()->addDay()),
        ]);

        return $order->fresh();
    }

    /** POST /premium/orders sebagai $user; mengembalikan respons. */
    protected function postOrder(User $user, int $planId, array $extra = [])
    {
        return $this->api('POST', '/api/v1/premium/orders', $user, ['plan_id' => $planId] + $extra);
    }

    protected function orderRow(int $id): object
    {
        return \Illuminate\Support\Facades\DB::table('premium_orders')->where('id', $id)->first();
    }
}
