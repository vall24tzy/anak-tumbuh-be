<?php

namespace App\Services\Payment;

use App\Exceptions\ApiException;

/**
 * FEAT-PAY-001: memilih penyedia dari konfigurasi dan menjaga FakeGateway (Contract Payment bagian 10, SoT FEAT
 * bagian 9). `fake` hanya dilayani bila PAYMENT_GATEWAY=fake DAN PAYMENT_FAKE_ENABLED=true DAN
 * PAYMENT_FAKE_WEBHOOK_SECRET terisi; selain itu 503 `payment_gateway_error` (details[0].reason = fake_disabled)
 * tanpa efek. Penyedia lain yang belum punya adapter (FEAT-PAY-004): 503 reason = gateway_not_configured.
 */
class PaymentGatewayManager
{
    /** @throws ApiException 503 */
    public function gateway(): PaymentGateway
    {
        $code = (string) config('payment.gateway');

        if ($code === FakeGateway::CODE) {
            $secret = config('payment.fake.webhook_secret');

            if (!config('payment.fake.enabled') || !is_string($secret) || $secret === '') {
                throw $this->unavailable('fake_disabled', 'Gateway pembayaran uji tidak aktif.');
            }

            return app(FakeGateway::class);
        }

        throw $this->unavailable('gateway_not_configured', 'Gateway pembayaran belum dikonfigurasi.');
    }

    private function unavailable(string $reason, string $message): ApiException
    {
        return new ApiException('payment_gateway_error', 503, $message, [
            ['field' => 'gateway', 'reason' => $reason, 'message' => $message],
        ]);
    }
}
