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

    // C-7 / N-2: batas minimum nominal (rupiah) per transaksi, diperiksa SAAT TRANSAKSI DIBUAT. Nilai awal 1 sama
    // dengan batas skema (price_idr > 0) sehingga tidak membatasi apa pun; isi dengan batas penyedia nyata saat
    // FEAT-PAY-004 (nilainya BELUM diverifikasi di sumber mana pun, jadi tidak ditebak di sini).
    'min_amount_idr' => (int) env('PAYMENT_MIN_AMOUNT_IDR', 1),

    // URL tujuan kembali setelah bayar di halaman penyedia (dikirim ke penyedia).
    'return_url' => env('PAYMENT_RETURN_URL'),

    // Verifikasi saat baca (Contract 4.3): pesanan harus lebih tua dari N detik, dan pemeriksaan terakhir lebih
    // lama dari M detik. Batas waktu panggilan keluar ditangani adapter (bawaan 3 detik).
    'verify_after_seconds'    => 60,
    'verify_interval_seconds' => 30,
    'gateway_timeout_seconds' => 3,

    // FEAT-PAY-002 (Contract Payment 7.1): batas ukuran body webhook (byte; lebih besar = 400 bad_request, diperiksa
    // sebelum verifikasi tanda tangan) dan throttle per IP (per menit). Nilai tetap di config, bukan env.
    'webhook_max_body_bytes'      => 65536,
    'webhook_throttle_per_minute' => 120,

    // FEAT-PAY-004 (adapter Midtrans). Semua kunci HANYA dari env/secret. Sejak 28 Okt 2026 Midtrans memisahkan Server Key
    // (memanggil API) dari Signature Secret Key (memeriksa signature_key webhook). `signature_key_previous` opsional,
    // hanya diisi selama rotasi kunci tanda tangan (kunci lama dan baru diterima bersamaan).
    'midtrans' => [
        'environment'            => env('MIDTRANS_ENVIRONMENT', 'sandbox'), // sandbox | production
        'server_key'             => env('MIDTRANS_SERVER_KEY'),
        'signature_key'          => env('MIDTRANS_SIGNATURE_KEY'),
        'signature_key_previous' => env('MIDTRANS_SIGNATURE_KEY_PREVIOUS'),
    ],

    'fake' => [
        'enabled'        => filter_var(env('PAYMENT_FAKE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'webhook_secret' => env('PAYMENT_FAKE_WEBHOOK_SECRET'),
    ],
];
