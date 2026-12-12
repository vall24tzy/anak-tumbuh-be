# FEAT-PAY-001 — Paket, pesanan, dan checkout gateway (catatan implementasi)

Tanggal: 10 Des 2026 · Dasar: Task Board Fitur v2.0 baris No 11; API-Contract-v1.3-Addendum-FEAT-Payment.md bagian 3, 4, 5, 6, 8, 9, 10, 11, 13 (di `feat/doc-003`, 96bd91f); DB-Design-v1.5-Errata-FEAT-Payment.md; SoT-Amendment-FEAT-DF01-DF22.md bagian 9 (KP-1 s/d KP-8, T-2b); Matrix v5.4 DRAF_2 #78 s/d #82.
Status: kode ditulis dan diperiksa sintaksnya (parser PHP 8, 40 berkas, 0 gagal). **Test BELUM dijalankan**: PHP tidak tersedia di sandbox dan Packagist tidak terjangkau. Hasil test yang sah hanya dari komputer lokal (lihat `docs/team-log/FEAT-PAY-001.md`).
Basis cabang: `feat/audit-001` (d27c557) digabung `feat/prem-001` (b4ac975) secara percobaan lokal tanpa konflik.

## 1. Cakupan

| Endpoint | Role | Catatan |
|---|---|---|
| `GET /premium/plans` | Student (aktif), Super Admin (semua) | tanpa paginasi, urut `duration_days`, `id`; tanpa middleware `premium` |
| `POST /premium/plans` | Super Admin | audit `premium_plan_create` |
| `PATCH /premium/plans/{id}` | Super Admin | allowlist `name`, `duration_days`, `price_idr`, `is_active`; `code` dan lainnya 422 `protected_field`; audit `premium_plan_update` hanya bila berubah (D-14) |
| `POST /premium/orders` | Student | body hanya `plan_id` (lainnya 422 `field_not_accepted`); 201 baru, 200 dipakai ulang; throttle 10/menit per akun |
| `GET /premium/orders` | Student (milik sendiri), Super Admin (semua) | paginasi §7; filter `status`; filter khusus Super Admin (`student_id`, `school_id`, `plan_id`, `created_from`, `created_to`), selain itu untuk Student 422 |
| `GET /premium/orders/{id}` | Student (milik sendiri; lain 404), Super Admin | verifikasi ke penyedia saat webhook tertunda (4.3) |

Tidak ada `DELETE` paket. Webhook (`POST /webhooks/payment`) dan tabel `payment_webhook_events` BUKAN bagian task ini (FEAT-PAY-002). Tidak ada adapter penyedia nyata (FEAT-PAY-004, menunggu DF-22).

## 2. Pengelolaan harga (keputusan Pemilik 10 Des 2026, memilih A)

- Harga, durasi, dan status aktif paket adalah data di tabel `premium_plans`, dikelola Super Admin lewat API tanpa deploy dan tanpa migration. Tidak ada angka harga di kode selain seeder.
- Nilai awal SEMENTARA (bukan harga final): `monthly` 30 hari Rp15.000 dan `yearly` 365 hari Rp150.000, lewat `PremiumPlanSeeder` yang dijalankan manual (`php artisan db:seed --class=PremiumPlanSeeder`) dan tidak dipanggil `DatabaseSeeder`. `firstOrCreate` per `code`: menjalankan ulang TIDAK menimpa harga yang sudah diubah Super Admin.
- Perubahan harga atau `duration_days` hanya berlaku untuk pesanan BARU. Pesanan menyalin `plan_code`, `plan_name`, `duration_days`, `amount_idr` saat dibuat; aktivasi memakai salinan itu, bukan paket terkini.
- Hanya Super Admin yang menulis paket (Headmaster/Teacher/Student 403). Nominal pesanan selalu dari paket di database, tidak pernah dari klien.

## 3. Keputusan yang diikuti (tidak dibuka ulang)

| Butir | Keputusan |
|---|---|
| `FakeGateway` | Dilayani hanya bila `PAYMENT_GATEWAY=fake` DAN `PAYMENT_FAKE_ENABLED=true` DAN `PAYMENT_FAKE_WEBHOOK_SECRET` terisi; selain itu 503 `payment_gateway_error`, `details[0].reason = fake_disabled`, tanpa efek. `APP_ENV` tidak dipakai. Flag hanya di scope Preview/lokal, tidak di Production. |
| Rahasia kosong | 503 `fake_disabled` (SoT bagian 9), bukan 401 (lihat gap G-1). |
| Harga minimum | `price_idr` >= 1 (Contract 3.2); batas penyedia diperiksa saat membuat transaksi, bukan saat paket dibuat. |
| CHECK C-8b | `status <> 'paid' OR (paid_at IS NOT NULL AND activated_until IS NOT NULL)`; kompatibel karena aktivasi menulis status, `paid_at`, `activated_from`, `activated_until` dalam satu UPDATE. |
| Batas PAY-001/PAY-002 | Aktivasi (7.2) ada di PAY-001 karena dipakai `GET /orders/{id}`; `PremiumActivationService::activate()` menerima `$recordEvent` yang dipanggil di dalam transaksi (kait untuk event webhook PAY-002). Webhook dan `payment_webhook_events` di PAY-002. |
| Status FakeGateway | Disimpan di Cache (konsisten antar-request di Preview); test memakai cache `array`. |

## 4. Perilaku penting

- **Pembuatan (4.1).** Urutan: penjaga gateway (503 tanpa efek) -> validasi paket -> tandai `expired` pesanan pending siswa yang lewat -> ambil pesanan `pending` yang ada (KP-5) atau buat baru dalam satu transaksi -> `createTransaction` DI LUAR transaksi -> simpan `payment_url` dan `gateway_reference`. Pesanan tanpa `payment_url` (baru atau lama) memanggil `createTransaction` lagi (idempoten per `gatewayOrderId`, T-3).
- **Kegagalan penyedia (N-2).** `GatewayRejectedException` = penolakan permanen: pesanan `failed` (`failure_reason = gateway_rejected`), 422. `GatewayUnavailableException` = sementara/tidak pasti: pesanan tetap `pending` tanpa URL, 502, dipulihkan POST berikutnya. Pengecualian lain tidak ditangkap (500, gagal lantang): adapter wajib membungkus kegagalan penyedia ke dua kelas itu.
- **Balapan.** Indeks unik parsial `(student_id, plan_id) WHERE status = 'pending'`. Pelanggaran dibaca ulang sekali: permintaan yang kalah mengembalikan pesanan pemenang (200).
- **Kedaluwarsa malas (bagian 6).** UPDATE bersyarat `WHERE status = 'pending' AND expires_at <= T`, dijalankan saat POST, daftar, dan show. Super Admin: seluruh tabel. Status `pending` yang lewat `expires_at` juga ditampilkan `expired` oleh resource.
- **Verifikasi saat baca (4.3).** Hanya pesanan `pending`, belum kedaluwarsa, dibuat >= 60 detik lalu, `gateway_checked_at` kosong atau >= 30 detik lalu. `gateway_checked_at` diisi juga saat inquiry gagal (C-3a). `paid` + nominal sama -> `PremiumActivationService`; `failed`/`expired` -> UPDATE bersyarat; penyedia tidak dapat dihubungi atau `fake` nonaktif -> status tersimpan, 200. Pesanan `expired`/`failed` tidak diverifikasi ulang (C-3b, batas yang diterima).
- **Aktivasi (7.2).** Kunci baris pesanan lalu siswa; `paid` -> `duplicate`; `from = max(T, premium_until)`; `until = from + duration_days` (hari kalender UTC); detik penuh; UPDATE pesanan bersyarat (pending/expired/failed -> paid, KP-3); `students.premium_until` lewat query langsung; audit `premium_order_paid` setelah commit (aktor dan target = siswa pembayar, KP-1; `entity_type = premium_order`). Hanya tingkat siswa.
- **Data.** Tidak ada kolom data kartu, kontak pembayar, atau payload mentah. Log hanya memuat id pesanan, tanpa payload dan tanpa rahasia. `created_at`/`updated_at` pesanan ditulis UTC (`freshTimestamp`) apa pun `APP_TIMEZONE`.

## 5. Gap yang dilaporkan (tidak diputuskan sepihak)

| ID | Gap | Penanganan |
|---|---|---|
| G-1 | Contract Payment bagian 10 butir 2 dan bagian 13 test 2 menulis 401 untuk flag aktif + rahasia kosong; SoT bagian 9 dan Board menulis 503. | Mengikuti SoT (503). Teks Contract perlu dikoreksi pada v1.4; tidak diubah di task ini. |
| G-2 | CHECK C-8b tidak ada di errata DB. | Dipasang atas persetujuan Pemilik; errata DB perlu satu baris tambahan (v1.4). |
| G-3 | Contract 4.3 tidak menyebut perlakuan inquiry `paid` dengan nominal berbeda pada jalur baca. | Tidak diaktifkan, dicatat `warning` (id pesanan saja). Perlu dikonfirmasi saat PAY-002 menyamakan jalur webhook. |
| G-4 | Contract tidak memetakan `InvalidWebhookPayloadException` (payload sah tanda tangan tetapi tidak dapat diterima adapter, mis. nominal pecahan, C-4) ke status HTTP. | Hanya kelas pengecualian dan test adapter di PAY-001; pemetaan HTTP ditentukan PAY-002. |
| G-5 | Board C-7 meminta harga minimum divalidasi saat paket dibuat; Contract 3.2 menyatakan sebaliknya. | Contract menang (minimum 1 saat paket dibuat). Batas minimum penyedia diperiksa saat transaksi dibuat: lihat bagian 7 (N-2). |
| G-6 | Permintaan benar-benar serentak tidak dapat dibuktikan di dalam `RefreshDatabase`. | Indeks unik dibuktikan langsung; balapan diuji manual (lihat team log) dan masuk FEAT-TEST-001. |
| G-7 | Paket yang dinonaktifkan setelah pesanan pending dibuat: POST ulang untuk paket itu menjawab 422 `plan_not_available` sebelum mengembalikan pesanan pending. | Mengikuti kalimat Contract 4.1 (paket nonaktif = 422). Pesanan pending lama tetap bisa dibaca dan dibayar lewat URL yang sudah ada. |

## 6. Berkas

Baru: `config/payment.php`; `app/Services/Payment/*` (PaymentGateway, GatewayTransaction, GatewayEvent, GatewayInquiry, FakeGateway, PaymentGatewayManager, PremiumPlanService, PremiumOrderService, PremiumActivationService, ActivationResult, `Exceptions/*`); `app/Models/PremiumPlan.php`, `PremiumOrder.php`; `app/Http/Controllers/V1/Payment/*`; `app/Http/Requests/Payment/*`; `app/Http/Resources/Payment/*`; `app/Http/Middleware/ThrottlePremiumOrder.php`; `routes/v1/payment.php`; migration `2026_12_10_100000_create_premium_plans_table` dan `2026_12_10_100100_create_premium_orders_table`; `database/seeders/PremiumPlanSeeder.php`; test di `tests/Feature/Payment/*` dan `tests/Concerns/PaymentTestHelpers.php`.
Diubah: `.env.example` (blok PAYMENT_*), `app/Models/AuditLog.php` (dua konstanta `ENTITY_*`), `app/Providers/AppServiceProvider.php` (limiter `premium-order`), `bootstrap/app.php` (alias `throttle.premium-order`), `routes/api.php` (satu `require`).

## 7. Rilis

Urutan: migration lewat session pooler 5432 (`DB_DIRECT_URL`) SEBELUM deploy kode, sesudah migration `entity_*` (AUDIT-001) dan `premium_until` (PREM-001). Seeder paket dijalankan manual. Production TIDAK boleh memuat `PAYMENT_GATEWAY=fake` maupun `PAYMENT_FAKE_ENABLED` (pemeriksaan runbook FEAT-RELEASE-001). Potensi konflik merge ringan dengan PREM-002: baris `require` di `routes/api.php`, daftar alias di `bootstrap/app.php`, dan `AppServiceProvider` (selesaikan dengan mempertahankan kedua sisi).

## 7. Perbaikan N-1 dan N-2 (hasil review 12 Des 2026; keputusan pemilik 10 Des 2026)

**N-2 (C-7).** Batas minimum nominal diperiksa **saat transaksi dibuat**, bukan saat paket dibuat atau diubah (Contract 3.2; pembuatan dan perubahan paket tetap hanya mensyaratkan `price_idr >= 1`). `config/payment.php` mendapat `min_amount_idr` (env `PAYMENT_MIN_AMOUNT_IDR`, nilai awal **1**, sama dengan batas skema sehingga tidak membatasi apa pun). Di `PremiumOrderService::provision()`, nominal pesanan di bawah batas ditolak sebagai penolakan permanen yang sama dengan penolakan penyedia: pesanan `failed` (`gateway_rejected`), respons 422 `payment_gateway_error`, **tanpa memanggil penyedia**. Tanpa kode galat atau nilai `failure_reason` baru. Nilai batas penyedia nyata belum diverifikasi di sumber mana pun; diisi saat FEAT-PAY-004. Catatan dokumen: tabel C-7 di `docs/team-log/FEAT-DOC-003.md` menulis "saat paket dibuat atau diubah" dan bertentangan dengan Contract 3.2; implementasi mengikuti Contract 3.2 dan keputusan pemilik.

**N-1.** `tests/Feature/Payment/PremiumOrderRaceAndMinimumTest.php` (9 test) mengunci: jalur ulang saat INSERT menabrak indeks unik parsial (lewat baris `pending` yang sudah lewat `expires_at`), pesanan `pending` berlaku dikembalikan tanpa INSERT, permintaan ganda berturut-turut menghasilkan satu pesanan dan satu transaksi (kedua 200), dan update `payment_url` bersyarat `status = pending` (pesanan yang berubah menjadi `paid` selagi `createTransaction` berjalan tidak ditimpa). Seluruh kode `app/` hanya berubah untuk N-2; N-1 murni test.

**Batas yang disadari.** Dua permintaan yang benar-benar serentak tetap tidak dapat dibuktikan di dalam `RefreshDatabase`. Uji manual untuk FEAT-TEST-001 (Preview, akun Student, paket aktif): kirim dua `POST /api/v1/premium/orders` dengan `plan_id` yang sama bersamaan (mis. dua terminal, `curl` dijalankan hampir bersamaan); hasil yang benar: tepat satu baris `premium_orders` berstatus `pending` untuk (siswa, paket) itu, kedua respons 200 atau 201 dengan `data.id` sama, dan `FakeGateway` hanya membuat satu transaksi.

