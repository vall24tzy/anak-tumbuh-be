# FEAT-PAY-003: rencana uji pembayaran Midtrans sandbox (DRAF, belum dijalankan)

**Tanggal:** 18 Des 2026 · **Status:** DRAF rencana. **Tidak ada hasil uji di dokumen ini.** Hasil resmi nanti di `docs/testing/FEAT-PAY-003-result.md`, dijalankan Pemilik terhadap BE uji dengan Midtrans **sandbox** (bukan uang sungguhan). Dasar: Board v2.0 baris FEAT-PAY-003; `docs/team-log/FEAT-PAY-004.md` (tabel detail penyedia, jawaban Pemilik 1 sampai 16, temuan pemeriksaan P-1 sampai P-6); `docs/addendum/FEAT-PAY-004.md`; `FEAT-TEST-001B` GAP-L-1; `FEAT-REVIEW-002` T-4.

## 1. Mengapa ini tidak bisa dengan FakeGateway

`FakeGateway` tidak punya jalur HTTP untuk menandai transaksi `paid`, jadi di Preview webhook `paid` selalu dijawab 503 `inquiry_not_paid` (GAP-L-1, REVIEW-002 T-4). Alur "bayar sampai premium aktif" hanya bisa dibuktikan dengan Midtrans sandbox. Itu satu-satunya cara juga membuktikan rumus tanda tangan (P-1).

## 2. Prasyarat (semua dari Pemilik, belum terpenuhi saat dokumen ini ditulis)

| # | Prasyarat | Status |
|---|---|---|
| 1 | BE uji berjalan dari commit gabungan `78b1519` (atau lebih baru). Vercel tidak auto-deploy; deploy lewat CLI | **belum** (BE uji masih kode `510dba9`) |
| 2 | Akun Midtrans **sandbox**; Server Key (izin Snap Checkout Write dan baca status; tambah Core API Read bila `GET status` 403) dan Signature Secret Key | [ISI Pemilik], status saja |
| 3 | Env BE uji: `PAYMENT_GATEWAY=midtrans`, `MIDTRANS_ENVIRONMENT=sandbox`, `MIDTRANS_SERVER_KEY`, `MIDTRANS_SIGNATURE_KEY`, `PAYMENT_RETURN_URL`; `PAYMENT_FAKE_ENABLED` jangan `true`; lalu deploy ulang | belum |
| 4 | Dashboard Midtrans sandbox: Payment Notification URL `https://<BE uji>/api/v1/webhooks/payment` | [ISI Pemilik] |
| 5 | Metode aktif: QRIS, satu VA (BCA), GoPay | belum |
| 6 | Paket premium (`PremiumPlanSeeder`) dan akun siswa uji non-premium untuk pembayaran. Pakai siswa yang **belum** dipakai TEST-003A/B agar `premium_until` tidak bentrok | cek di BE uji |
| 7 | FE pembayaran (FE-PAY-001 dan FE-PAY-002) bila ingin uji dari UI; uji API tidak menunggu FE | status FE |

Tidak ada kunci atau token di berkas ini atau di repo. Nilai hanya lewat env/secret.

## 3. Urutan uji (satu transaksi sandbox kecil dulu)

Jalankan berurutan; **berhenti** di langkah yang gagal dan catat tanpa memperbaiki dengan menebak.

| Langkah | Tindakan | Hasil yang diharapkan | Menjawab |
|---|---|---|---|
| S0 | `GET /up`, login siswa uji, `GET /api/v1/premium/plans` | 200; daftar paket | prasyarat |
| S1 | `POST /api/v1/premium/orders` (siswa, satu paket) | 201 dengan `payment_url` di host `app.sandbox.midtrans.com`; pesanan `pending` | P-5 (`expiry` tanpa `start_time` diterima?); jawaban 7, 10 |
| S1x | Bila S1 gagal 422 `gateway_rejected` | catat HTTP dan isi galat dari log Midtrans/dashboard; cadangan: kirim `start_time` (perubahan kode, butuh persetujuan) | P-5 |
| S2 | Buka `payment_url`; pilih QRIS; bayar dengan simulator sandbox | halaman bayar tampil; simulator menerima | AC 2 (QRIS) |
| S3 | Tunggu notifikasi; `GET /api/v1/premium/orders/{id}` | pesanan `paid`; `GET /auth/me` siswa `is_premium: true`, `premium_until` bertambah sesuai paket | **AC 3**, P-1 (rumus tanda tangan benar) |
| S4 | Ulangi S1 sampai S3 untuk VA BCA | `paid`, premium bertambah | AC 2 (VA) |
| S5 | Ulangi untuk GoPay | `paid`, premium bertambah | AC 2 (e-wallet) |
| S6 | Pesanan baru, jangan dibayar sampai `expires_at` | `GET` menampilkan `expired` walau belum ada webhook; tidak ada premium | jawaban 8 (tidak mengandalkan webhook `expire`) |
| S7 | Pesanan baru, batalkan/gagalkan lewat simulator (cancel atau deny) | `failed`, tanpa premium | pemetaan status |
| S8 | Pesanan sudah `expired`, lalu simulasikan bayar terlambat | perilaku sesuai kontrak PAY-002 (paid setelah expired); catat apa yang terjadi | KP-3 |
| S9 | Kirim ulang notifikasi yang sama (dari dashboard bila ada) | `duplicate`; `premium_until` tidak bertambah dua kali | idempotensi, `event_id` |
| S10 | Kirim notifikasi dengan tanda tangan salah (curl dengan body sandbox yang diubah satu karakter) | 401 `invalid_signature`, tanpa efek | P-4, keamanan |
| S11 | Cek `GET status` untuk transaksi Snap yang belum memilih metode (sebelum S2) | bentuk persis: HTTP 404 atau HTTP 200 dengan `status_code` 404; adapter menganggap `pending` | jawaban 11 |

## 4. Bukti yang disimpan (tanpa kunci)

- Satu payload notifikasi contoh per metode (QRIS, VA BCA, GoPay): hapus `signature_key`, `merchant_id`, dan data pribadi sebelum disimpan. Catat apakah `fraud_status` ada pada non-kartu (jawaban 15).
- Kode HTTP dan bentuk respons pembuatan transaksi (201 atau 200), respons `GET status` untuk S11, dan respons Midtrans bila `order_id` sengaja dikirim dua kali (jawaban 9; hanya lewat panggilan manual terpisah, bukan lewat BE).
- Waktu respons webhook `paid` (mencakup `inquire` ke Midtrans) terhadap saran Midtrans di bawah 5 detik (jawaban 14); waktu respons pembuatan pesanan.
- Nominal minimum per metode terkecil yang diterima sandbox (jawaban 5), untuk mengisi `PAYMENT_MIN_AMOUNT_IDR`.
- Zona waktu `transaction_time` (jawaban 13); tidak dipakai mengisi `occurred_at` sebelum diverifikasi.
- Izin Server Key yang terbukti cukup untuk `GET status` (jawaban 12).

## 5. Kriteria selesai FEAT-PAY-003

1. S1 sampai S5 lulus untuk tiga metode (AC 2) dan S3 membuktikan webhook sungguhan mengaktifkan premium (AC 3).
2. S6, S9, S10 lulus (kedaluwarsa tanpa webhook, idempoten, tanda tangan salah ditolak).
3. Butir "PERLU DIVERIFIKASI" di tabel detail penyedia PAY-004 diperbarui menjadi "terverifikasi (tanggal)" atau "gagal, diputuskan: ..."; P-5 dan P-2 ditutup atau diputuskan.
4. Hasil dicatat di `docs/testing/FEAT-PAY-003-result.md` dari komputer Pemilik; transaksi sandbox saja.

## 6. Di luar cakupan

Uang sungguhan, akun Production, dan syarat Production (FEAT-LEGAL-001 dan DF-20/FEAT-HOST-001), metode dan harga final (OPEN-03), refund (DF-21, manual lewat penyedia), uji beban.

## 7. Tabel hasil (KOSONG; diisi Pemilik)

| Langkah | Tanggal | Hasil | Catatan |
|---|---|---|---|
| S0 |  |  |  |
| S1 |  |  |  |
| S2 |  |  |  |
| S3 |  |  |  |
| S4 |  |  |  |
| S5 |  |  |  |
| S6 |  |  |  |
| S7 |  |  |  |
| S8 |  |  |  |
| S9 |  |  |  |
| S10 |  |  |  |
| S11 |  |  |  |
