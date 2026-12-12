# FEAT-PAY-002 — Webhook pembayaran dan aktivasi premium (catatan implementasi)

Tanggal: 12 Des 2026 · Dasar: Task Board Fitur v2.0 baris FEAT-PAY-002; API-Contract-v1.3-Addendum-FEAT-Payment.md bagian 7, 8, 9, 10, 11, 13 (di `feat/doc-003`, `d414ece`, termasuk koreksi 12 Des: rahasia kosong = 503); DB-Design-v1.5-Errata-FEAT-Payment.md bagian 1.3; SoT-Amendment-FEAT-DF01-DF22.md bagian 9 (KP-1 s/d KP-8, T-2b) dan bagian 11 (DF-22 = Midtrans); Matrix v5.4 DRAF_2 #82.
Status: kode selesai. Hasil test lokal (12 Des 2026): `PaymentWebhookTest` 28 lulus; test penuh 854 lulus, 0 gagal (rincian di `docs/team-log/FEAT-PAY-002.md`). Sandbox tidak punya PHP; hasil sah hanya dari komputer lokal.
Basis cabang: `feat/pay-001` (`17bb077`), yang memuat `feat/audit-001` (d27c557) dan `feat/prem-001` (b4ac975). Dependency: FEAT-PAY-001 (ada), FEAT-DOC-003 dinyatakan DONE oleh Pemilik pada 12 Des 2026 (revisi 3 tanpa koreksi yang menahan; koreksi 503 `fake_disabled` d414ece).

## 1. Cakupan

`POST /api/v1/webhooks/payment` (publik, tanpa JWT, hanya POST), tabel `payment_webhook_events`, dan penggunaan `PremiumActivationService::activate()` dengan kait `$recordEvent`. Tidak ada adapter penyedia nyata (FEAT-PAY-004, Midtrans) dan tidak ada endpoint baca event (operator membaca lewat database).

## 2. Keputusan Pemilik 12 Des 2026 yang diikuti

| Butir | Keputusan |
|---|---|
| DOC-003 | DONE |
| Rahasia kosong | `fake` aktif tetapi `PAYMENT_FAKE_WEBHOOK_SECRET` kosong = 503 `payment_gateway_error`, `details[0].reason = fake_disabled` (SoT bagian 9), bukan 401. Koreksi teks Contract dicatat untuk v1.4 (sudah dikerjakan pada d414ece). |
| Body besar | Lebih dari 64 KB = 400 `bad_request` (`details[0].reason = payload_too_large`), diperiksa SEBELUM verifikasi tanda tangan. Batas di `config/payment.php` (`webhook_max_body_bytes`, 65536). |
| Payload ditolak adapter | Tanda tangan sah tetapi isi tidak dapat diterima (mis. nominal pecahan, `event_id` > 100 karakter) = 422 `validation_failed`, TANPA baris event. |
| Pencocokan | Pesanan dicari lewat `gateway_order_id` DAN `gateway` yang sama dengan adapter aktif; beda penyedia = `order_not_found`. |
| Review keamanan | Pemeriksaan statis dan daftar periksa internal (team log), ditambah test otomatis; tidak ada review pihak kedua. |

## 3. Urutan pemrosesan (Contract 7.1)

| # | Langkah | Hasil |
|---|---|---|
| 0 | Ukuran body (header `Content-Length` lalu isi); penjaga gateway | 400 `bad_request`; 503 `fake_disabled` / `gateway_not_configured`, tanpa efek |
| 1 | `verifyWebhook(rawBody, headers)` di adapter | 401 `invalid_signature` (tanpa baris, tanpa efek); payload tidak dapat diterima 422 `validation_failed` (tanpa baris) |
| 3 | `(gateway, event_id)` sudah ada | 200 `duplicate` |
| 4 | Pesanan tidak ada atau milik penyedia lain | event `rejected_order_not_found`, 422 `order_not_found` |
| 4a | Pesanan sudah `paid` | event `ignored`, 200 `ignored`, tanpa inquiry, tanpa perpanjangan |
| 5 | `paid` dengan nominal webhook kosong atau beda | event `rejected_amount_mismatch`, 422 `amount_mismatch` (`reason = webhook_amount`) |
| 6 | `pending` | event `ignored`, 200. `failed`/`expired`: UPDATE bersyarat dari `pending` + event dalam satu transaksi (`processed`; bila bukan `pending`: `ignored`) |
| 7 | `paid`: `inquire` di luar transaksi | paid + nominal beda: event `rejected_inquiry_mismatch`, 422 `amount_mismatch` (`reason = inquiry_amount`). Gagal / belum paid: 503 `payment_gateway_error` (`inquiry_failed` / `inquiry_not_paid`) TANPA event |
| 8 | Aktivasi (7.2) | event `processed` di dalam transaksi aktivasi; 200 `processed` |

Bentrok kunci unik saat menulis event (dua pengiriman event yang sama bersamaan) = transaksi yang kalah digulung tanpa efek, 200 `duplicate`. Aktivasi yang menemukan pesanan sudah `paid` di dalam kunci (dua event berbeda bersamaan) = 200 `duplicate`, tanpa baris event.

## 4. Gap yang dilaporkan

| ID | Gap | Penanganan |
|---|---|---|
| G-1 | Inquiry menjawab `paid` tetapi tanpa nominal. Contract diam; adapter wajib mengisi nominal untuk `paid`. | Diperlakukan sebagai inquiry gagal (503 `inquiry_failed`, tanpa event) supaya dicoba ulang, bukan penolakan permanen yang bisa menahan uang masuk. |
| G-2 | Notifikasi Midtrans (FEAT-PAY-004) memakai SHA512 atas bidang tertentu, bukan HMAC atas body mentah, dan `gross_amount` berupa string desimal. | Tidak berdampak pada PAY-002: seluruh verifikasi dan pemetaan format ada di balik `PaymentGateway`. Kalimat "kewajiban umum: body mentah" (Contract 7.1) dan Matrix #82 perlu dilonggarkan sebelum PAY-004 (catatan pembanding DOC-003). |
| G-3 | Penyedia nyata dapat mengulang webhook `paid` yang inquiry-nya belum paid; sesudah penyedia berhenti mengulang, pesanan tetap `pending`. | Dipulihkan oleh verifikasi saat baca (PAY-001) atau operator; batas yang sudah tertulis di Contract 7.1 butir 7. |
| G-4 | Throttle per IP bergantung pada `TRUSTED_PROXIES` benar di Vercel (C-6). | Tidak dapat dibuktikan lokal; masuk FEAT-TEST-001 / Preview. |
| G-5 | Perilaku dua webhook yang benar-benar serentak. | Dibuktikan tidak langsung (urutan kunci lewat `DB::listen`, bentrok unik yang disimulasikan); uji manual dan Preview dicatat di team log. |
| G-6 | Pengiriman ulang `rejected_*` memakai `event_id` yang sama dijawab 200 `duplicate` (event sudah dicatat), bukan 422 lagi. | Sesuai errata ("event ganda ... jawabannya duplicate") dan Contract 7.1 butir 3. |

## 5. Berkas

Baru: `app/Services/Payment/PaymentWebhookService.php`; `app/Models/PaymentWebhookEvent.php`; `app/Http/Controllers/V1/Payment/PaymentWebhookController.php`; `routes/v1/webhook.php`; migration `2026_12_12_100000_create_payment_webhook_events_table`; `tests/Feature/Payment/PaymentWebhookTest.php`.
Diubah: `config/payment.php` (dua nilai: `webhook_max_body_bytes`, `webhook_throttle_per_minute`), `app/Providers/AppServiceProvider.php` (limiter `payment-webhook`), `routes/api.php` (satu `require`).
Tidak berubah: `PremiumActivationService` (kait `$recordEvent` sudah ada dari PAY-001), `FakeGateway`, `PaymentGatewayManager`, `.env.example` (tidak ada variabel baru).

## 6. Rilis

Migration lewat session pooler 5432 (`DB_DIRECT_URL`) SEBELUM deploy kode, sesudah migration `premium_orders` (PAY-001). Production tidak boleh memuat `PAYMENT_GATEWAY=fake` maupun `PAYMENT_FAKE_ENABLED` (runbook FEAT-RELEASE-001). URL webhook (`/api/v1/webhooks/payment`) didaftarkan di dashboard penyedia hanya setelah FEAT-PAY-004 dan akun sandbox (FEAT-LEGAL-001); uang sungguhan tetap menunggu DF-20.
