<?php

use App\Http\Controllers\V1\Payment\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

// FEAT-PAY-002 (Contract Payment 7.1; Matrix #82): webhook pembayaran, PUBLIK (di luar grup `jwt`). Penyedia memanggil
// dari banyak IP: throttle 120 per menit per IP (config payment.webhook_throttle_per_minute). Tidak ada GET: hanya POST.
// Verifikasi tanda tangan dilakukan di adapter penyedia (FEAT-PAY-004 untuk penyedia nyata).

Route::post('webhooks/payment', [PaymentWebhookController::class, 'handle'])->middleware('throttle:payment-webhook');
