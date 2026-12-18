# FEAT-PAY-004 tahap 1: adapter Midtrans (Snap) di balik `PaymentGateway`

**Tanggal:** 16 Des 2026 · **Cabang:** `deploy/feat-pay-004`, dari `deploy/feat-integ-001` (510dba9) · **Dasar:** keputusan DF-22 (penyedia = Midtrans), Contract Payment bagian 10 dan 11 (interface `PaymentGateway`), `FEAT-PAY-001.md`, `FEAT-PAY-002.md`, dan lampiran `MIDTRANS-referensi-ringkas-16Des2026.md` (ringkasan bersumber dokumentasi resmi Midtrans, diambil 16 Des 2026). Detail per butir dan sumbernya ada di tabel "detail penyedia" pada `docs/team-log/FEAT-PAY-004.md`.

Sifat perubahan: **additive**. Tidak ada logika pesanan, webhook, premium, kartu QR, import, migrasi, atau dependensi composer yang diubah. `FakeGateway` dan aturannya (T-2b) tidak berubah.

## 1. Yang ditambahkan

| Berkas | Isi |
|---|---|
| `app/Services/Payment/MidtransGateway.php` (baru) | Adapter: `createTransaction` (Snap), `verifyWebhook` (tanda tangan atas string mentah), `inquire` (API status). HTTP client bawaan Laravel (`Http`), tanpa paket baru |
| `app/Services/Payment/PaymentGatewayManager.php` | Cabang `midtrans`; dilayani hanya bila lingkungan valid dan kedua kunci terisi, selain itu 503 `gateway_not_configured` (perilaku untuk kode lain tidak berubah) |
| `config/payment.php` | Hanya kunci `midtrans.*` |
| `.env.example` | Hanya nama variabel (tanpa nilai) |
| `tests/Feature/Payment/MidtransGatewayTest.php`, `MidtransGatewayFlowTest.php` | Test (semua dengan `Http::fake`) |

## 2. Konfigurasi (semua dari env/secret)

| Variabel | Arti |
|---|---|
| `PAYMENT_GATEWAY=midtrans` | memilih adapter |
| `MIDTRANS_ENVIRONMENT` | `sandbox` (bawaan) atau `production`; nilai lain = 503 `gateway_not_configured` |
| `MIDTRANS_SERVER_KEY` | Server Key: hanya untuk memanggil API (buat transaksi, cek status) |
| `MIDTRANS_SIGNATURE_KEY` | Signature Secret Key: hanya untuk memeriksa `signature_key` webhook. **Terpisah dari Server Key** sejak 28 Okt 2026 |
| `MIDTRANS_SIGNATURE_KEY_PREVIOUS` | opsional, hanya selama rotasi: kunci lama dan baru diterima bersamaan |

## 3. Perilaku adapter

**Buat transaksi** (`POST {app host}/snap/v1/transactions`, host sandbox `app.sandbox.midtrans.com`, production `app.midtrans.com`). `Authorization: Basic base64(SERVER_KEY:)`. Body: `transaction_details.order_id` (= `gateway_order_id`), `transaction_details.gross_amount` (integer), `expiry {unit: minute, duration}`, dan `callbacks.finish` bila `PAYMENT_RETURN_URL` terisi. `payment_url` = `redirect_url` dari respons (wajib `https://`). `description` tidak dikirim.
- `duration` = menit tersisa sampai `expires_at` pesanan, dibulatkan ke atas, dijepit 5 menit sampai 7 hari (10080). Midtrans Snap tidak mengirim webhook saat halaman kedaluwarsa, jadi status `expired` tetap ditentukan sisi BE (`expires_at`), bukan menunggu webhook.
- `order_id` wajib maksimal 50 karakter dan hanya huruf, angka, `- _ ~ .`; pelanggaran = `GatewayRejectedException` tanpa memanggil jaringan. Format `ATP-{id}-{8 acak}` yang sudah ada memenuhinya.
- Klasifikasi kegagalan (sesuai komentar interface): HTTP 401, 403, 408, 429, 5xx, dan jaringan/timeout = `GatewayUnavailableException` (pesanan tetap `pending`, POST berikutnya mengulang); 4xx lain = `GatewayRejectedException` (pesanan `failed`, 422). Pesan galat dan log hanya memuat kode status HTTP dan id pesanan, tidak pernah kunci atau isi respons.

**Webhook** (`verifyWebhook`). `signature_key` ada di dalam body (bukan header; header diabaikan). `SHA512(order_id + status_code + gross_amount + kunci)` dihitung dari string mentah (`gross_amount` apa adanya, mis. `"15000.00"`); `gross_amount` yang bukan string dianggap bahan tanda tangan tidak lengkap. Semua kunci yang dikonfigurasi dicoba dengan `hash_equals`. Body bukan JSON atau bahan tanda tangan hilang = `InvalidWebhookSignatureException` (401). Setelah terautentikasi: `transaction_status` hilang atau `gross_amount` bukan bilangan bulat rupiah (`"15000"` atau `"15000.00"` sah, `"15000.50"` ditolak, tidak dibulatkan) = `InvalidWebhookPayloadException` (422).

**Pemetaan status** (lampiran bagian 5 dan 2; keputusan teknis konservatif):

| Midtrans | Status netral |
|---|---|
| `settlement` dengan `status_code` 200 dan `fraud_status` kosong atau `accept` | `paid` |
| `capture` (khusus kartu) dengan `status_code` 200 dan `fraud_status` `accept` | `paid` |
| `settlement` atau `capture` dengan `fraud_status` `deny` | `failed` |
| `settlement` atau `capture` selain baris di atas (mis. `status_code` bukan 200, `fraud_status` `challenge`, atau `capture` tanpa `fraud_status`) | `pending` |
| `pending` | `pending` |
| `expire` | `expired` |
| `cancel`, `deny`, `failure` | `failed` |
| `authorize`, `refund`, `partial_refund`, nilai tak dikenal | `pending` (C-4) |

**ID event.** Midtrans tidak mengirim id event, sedangkan layanan webhook memakai `(gateway, event_id)` untuk dedup. `event_id` = `mt-` + SHA256 dari `order_id | transaction_id | transaction_status | status_code | fraud_status`. Kiriman ulang yang sama menghasilkan id yang sama (duplicate); perubahan status menghasilkan id baru. Panjang 67 karakter (batas 100). `occurredAt` selalu null (zona waktu `transaction_time` tidak ada di lampiran dan tidak dipakai logika mana pun).

**Cek status** (`inquire`): `GET {api host}/v2/{order_id}/status`, host `api.sandbox.midtrans.com` atau `api.midtrans.com` (BERBEDA dari host Snap). Jawaban HTTP 404, atau body dengan `status_code` `404`, atau `status_message` memuat "payment not found" = `pending` tanpa nominal (pelanggan belum memilih metode; bukan galat). Galat lain, respons tak terbaca, atau tanpa `transaction_status` = `GatewayUnavailableException`.

## 4. Keputusan teknis kecil (bukan dari SoT)

1. Pemetaan `paid` konservatif seperti di tabel (hanya `status_code` 200 dan `fraud_status` `accept`; `fraud_status` boleh kosong hanya untuk `settlement`, karena kehadirannya pada non-kartu tidak terbukti; wajib untuk `capture`/kartu, keputusan Pemilik 16 Des 2026). Layanan webhook tetap mengonfirmasi lewat `inquire` sebelum aktivasi. Aturan kartu hanya didasarkan pada `capture` karena nilai `payment_type` kartu tidak ada di lampiran.
2. Rumus `event_id` di atas.
3. Kunci server atau signature kosong, atau lingkungan tidak valid: 503 `gateway_not_configured` dari manager (bukan galat adapter).
4. Token Snap tidak disimpan sebagai `gateway_reference` (sama sensitifnya dengan `redirect_url`); referensi transaksi baru diketahui dari notifikasi (`transaction_id`).

## 5. Batas yang diketahui

- `payment.min_amount_idr` **tidak diubah** (tetap 1): batas minimum nominal Midtrans tidak ada di lampiran. Diisi bila sudah diverifikasi.
- Idempotensi `createTransaction` per `gatewayOrderId` bergantung pada penyedia: Midtrans hanya mengizinkan satu `order_id` sekali pakai, dan respons untuk `order_id` ganda tidak ada di dokumentasi yang terbaca (keputusan Pemilik 16 Des 2026: desain yang aman adalah pesanan baru dengan `order_id` baru, bukan mengulang `order_id` yang sama). Bila jawaban pertama hilang (timeout) setelah transaksi dibuat, pemanggilan ulang kemungkinan ditolak 4xx dan pesanan menjadi `failed` (`gateway_rejected`); siswa membuat pesanan baru, transaksi lama kedaluwarsa sendiri. Tidak ada uang hilang (belum ada `payment_url` yang diberikan). Perlu diverifikasi di sandbox.
- Pada webhook `paid`, layanan memanggil `inquire` di dalam request yang sama. Batas waktu panggilan keluar 3 detik (`payment.gateway_timeout_seconds`); Midtrans menyarankan jawaban di bawah 5 detik. Bila Midtrans lambat, hasilnya 503 dan Midtrans mengirim ulang (aman, KP-3).

## 6. Test

`MidtransGatewayTest` (kontrak yang sama dengan `FakeGatewayContractTest`, plus tanda tangan benar/salah, rotasi kunci, string mentah, pemetaan status, nominal, 404, galat 4xx/5xx/timeout menjadi `GatewayRejected`/`GatewayUnavailable`, tidak ada kebocoran rahasia, manager) dan `MidtransGatewayFlowTest` (buat pesanan, webhook settlement/expire/cancel/pending, duplikat, nominal berbeda, inquire gagal, melalui layanan PAY-001/PAY-002 yang sudah ada). Hasil dan yang belum terbukti: `docs/team-log/FEAT-PAY-004.md`.
