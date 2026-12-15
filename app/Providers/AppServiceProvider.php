<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // SECURITY-001: URL yang dibuat aplikasi (mis. URL foto Student) memakai https bila dipaksa.
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        $this->registerLoginIdentifierLimiter();
        $this->registerPasswordChangeLimiter();
        $this->registerQrCardsLimiter();
        $this->registerPremiumOrderLimiter();
        $this->registerPaymentWebhookLimiter();
    }

    /**
     * F-23 (Matrix v3.1, keputusan FINAL): rate limit login punya DUA counter
     * independen, per IP DAN per identifier, masing-masing 5 percobaan/menit.
     *  - per IP         : `throttle:5,1` bawaan Laravel (kunci domain|IP), tidak diubah.
     *  - per identifier : limiter `login-identifier` di bawah. Identifier = `username`
     *                     (login staff) atau `nisn` (login Student password). Request
     *                     tanpa keduanya (login QR memakai `qr_payload`; body kosong)
     *                     memakai IP sebagai identifier, jadi bucket ini hanya
     *                     menduplikasi counter IP untuk route tersebut.
     * Keduanya dipasang sebagai middleware terpisah; terlampauinya salah satu =
     * 429 `rate_limit_exceeded` (ThrottleRequestsException -> defaultErrorCode F-47).
     * Counter tidak digabung menjadi satu kunci IP+identifier.
     */
    protected function registerLoginIdentifierLimiter(): void
    {
        RateLimiter::for('login-identifier', function (Request $request) {
            foreach (['username' => 'username', 'nisn' => 'nisn'] as $field => $prefix) {
                $value = $request->input($field);

                if ((is_string($value) || is_int($value)) && trim((string) $value) !== '') {
                    return Limit::perMinute(5)->by($prefix . ':' . trim((string) $value));
                }
            }

            return Limit::perMinute(5)->by('ip:' . $request->ip());
        });
    }

    /**
     * SECURITY-001 butir 5 (keputusan pemilik): limiter `password-change` untuk reset-password
     * (headmasters, teachers, students) dan auth/change-password.
     *  - Kunci = ID user penggugah (dari jwt), TANPA IP; kuota 10 request/menit.
     *  - Satu limiter bernama = satu bucket per user yang DIBAGI keempat route (bukan 10 per route).
     *  - Diterapkan oleh middleware `throttle.password` (ThrottlePasswordChange), BUKAN `throttle:` bawaan, supaya berjalan
     *    setelah jwt dan role (lihat penjelasan di kelasnya). Karena itu hanya request yang lolos autentikasi dan role
     *    yang dihitung; request tanpa token (401) atau role salah (403) tidak memakai kuota.
     *  - Terlampaui = 429 `rate_limit_exceeded` (F-47), pola sama dengan F-23. Login tidak diubah.
     */
    protected function registerPasswordChangeLimiter(): void
    {
        RateLimiter::for('password-change', function (Request $request) {
            return Limit::perMinute(10)->by('user:' . (auth('api')->id() ?? 'anon'));
        });
    }

    /**
     * FEAT-QR-001 (DF-07, addendum FEAT-QR-Cards-School bagian 1.1): limiter `qr-cards` untuk
     * POST /rombels/{rombel_id}/qr-cards. Kunci = ID user dari jwt (guard `api`), TANPA IP; kuota 5 request/menit.
     * Bucket terpisah dari `password-change`. Diterapkan oleh middleware `throttle.qr-cards` (ThrottleQrCards),
     * BUKAN `throttle:` bawaan (alasan sama dengan ThrottlePasswordChange: prioritas middleware).
     */
    protected function registerQrCardsLimiter(): void
    {
        RateLimiter::for('qr-cards', function (Request $request) {
            return Limit::perMinute(5)->by('user:' . (auth('api')->id() ?? 'anon'));
        });
    }

    /**
     * FEAT-PAY-001 (Contract Payment 4.1): pembuatan pesanan premium dibatasi 10 per menit PER AKUN (kunci = id user
     * dari guard `api`). Diterapkan lewat ThrottlePremiumOrder (bukan `throttle:` bawaan) supaya berjalan sesudah
     * `jwt` dan `role`, dengan alasan yang sama seperti `password-change`.
     */
    protected function registerPremiumOrderLimiter(): void
    {
        RateLimiter::for('premium-order', function (Request $request) {
            return Limit::perMinute(10)->by('user:' . (auth('api')->id() ?? 'anon'));
        });
    }

    /**
     * FEAT-PAY-002 (Contract Payment 7.1): webhook pembayaran publik dibatasi per IP (penyedia memakai banyak IP, bawaan
     * 120 per menit, dapat diubah lewat config payment.webhook_throttle_per_minute). Tidak ada autentikasi, jadi
     * `throttle:` bawaan aman dipakai (kunci per IP, bukan per akun). Nilai IP benar hanya bila TRUSTED_PROXIES benar
     * di Vercel (C-6): dibuktikan di Preview.
     */
    protected function registerPaymentWebhookLimiter(): void
    {
        RateLimiter::for('payment-webhook', function (Request $request) {
            return Limit::perMinute((int) config('payment.webhook_throttle_per_minute', 120))->by('ip:' . $request->ip());
        });
    }
}
