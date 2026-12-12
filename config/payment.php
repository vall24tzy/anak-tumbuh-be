<?php

// FEAT-PAY-001 (Contract Payment bagian 10, 11). Semua nilai rahasia HANYA dari env; tidak ada di repo atau log.
// `.env.example` hanya memuat nama variabel dan nilai lokal (PAYMENT_GATEWAY=fake, rahasia kosong).
//
// `fake` hanya dilayani bila PAYMENT_GATEWAY=fake DAN PAYMENT_FAKE_ENABLED=true DAN PAYMENT_FAKE_WEBHOOK_SECRET terisi
// (SoT-Amendment FEAT bagian 9, T-2b). APP_ENV tidak dipakai sebagai pembeda. PAYMENT_FAKE_ENABLED hanya diisi pada
// scope Preview/lokal, tidak pada Production.

return [
    // Kode penyedia aktif: `fake` atau kode adapter nyata (FEAT-PAY-004).
    'gateway' => env('PAYMENT_GATEWAY', 'fake'),

    // KP-2: masa berlaku pesanan pending (menit); bawaan 24 jam.
    'order_ttl_minutes' => (int) env('PAYMENT_ORDER_TTL_MINUTES', 1440),

    // URL tujuan kembali setelah bayar di halaman penyedia (dikirim ke penyedia).
    'return_url' => env('PAYMENT_RETURN_URL'),

    // Verifikasi saat baca (Contract 4.3): pesanan harus lebih tua dari N detik, dan pemeriksaan terakhir lebih
    // lama dari M detik. Batas waktu panggilan keluar ditangani adapter (bawaan 3 detik).
    'verify_after_seconds'    => 60,
    'verify_interval_seconds' => 30,
    'gateway_timeout_seconds' => 3,

    'fake' => [
        'enabled'        => filter_var(env('PAYMENT_FAKE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'webhook_secret' => env('PAYMENT_FAKE_WEBHOOK_SECRET'),
    ],
];
