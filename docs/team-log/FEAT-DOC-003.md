# FEAT-DOC-003 — Laporan (kontrak dan skema pembayaran premium mandiri)

**Status:** DRAF 5 Des 2026 (Orang 2). Keputusan **K-1 s/d K-8 dijawab Pemilik 5 Des 2026: setuju dengan semua rekomendasi**; tiga berkas sudah memakainya. **Menunggu:** review Orang 1 (AC butir 4) dan tanda tangan tertulis keputusan. Kode pembayaran (FEAT-PAY-001 dan seterusnya) **belum boleh dimulai** sebelum task ini DONE.
**Berkas:** `API-Contract-v1.3-Addendum-FEAT-Payment.md` (endpoint, status pesanan, webhook, aktivasi, audit, galat, test acuan), `DB-Design-v1.5-Errata-FEAT-Payment.md` (tabel `premium_plans`, `premium_orders`, `payment_webhook_events`; tanpa perubahan skema tabel lama), `Authorization_Matrix_ANAKTUMBUH_v5_4_DRAF_2.xlsx` (baris #78 s/d #82, Business Rules #32 s/d #35, Role Summary, Changelog; baris #1 s/d #77 tidak berubah).
**Tidak bergantung penyedia (DF-22):** semua hal spesifik penyedia ada di balik interface `PaymentGateway` (FEAT-PAY-004). **Uang sungguhan tetap menunggu DF-20** (D-32, D-33).

## Cakupan terhadap AC board

| AC | Status | Letak |
|---|---|---|
| (1) Tiap endpoint memuat path, role, request, response, galat, contoh | Terpenuhi | Contract Payment bagian 3 s/d 4.5 dan 7 |
| (2) Alur status pesanan; webhook ganda, terlambat, dan nominal salah | Terpenuhi | bagian 5, 7.1, 7.2 |
| (3) Refund manual dan riwayat (DF-21), paket dan harga (DF-17), field tak bergantung penyedia | Terpenuhi | bagian 1, 3, 4, 11 |
| (4) Review Orang 1 tercatat | **Belum** | menunggu |
| (5) Konflik antar-SoT dilaporkan, bukan diputuskan diam-diam | Terpenuhi | laporan ini |

## Keputusan Pemilik (5 Des 2026)

| ID | Keputusan |
|---|---|
| K-1 | Aktor audit aksi SYSTEM = siswa pembayar; `actor_user_id` tetap NOT NULL; aksi `premium_order_paid`. |
| K-2 | Pesanan `pending` berlaku 24 jam (konfigurasi `PAYMENT_ORDER_TTL_MINUTES`). |
| K-3 | Uang yang benar-benar masuk (penyedia mengonfirmasi paid, nominal cocok) selalu diaktifkan, juga untuk pesanan `expired` atau `failed`. |
| K-4 | Durasi dalam hari tetap (`duration_days`; mis. 30 dan 365), bukan bulan kalender. |
| K-5 | Pesanan `pending` kedua untuk paket yang sama mengembalikan pesanan yang ada (200). |
| K-6 | Siswa yang sudah premium lewat kelas atau sekolah boleh membeli (memperpanjang tingkat siswa). |
| K-7 | Tidak ada penanda refund pada pesanan di v1; refund hanya lewat pengurangan `premium_until` oleh Super Admin. |
| K-8 | Perubahan paket oleh Super Admin diaudit (`premium_plan_create`, `premium_plan_update`). |

## Konflik dan gap antar-SoT

**CONFLICT-1 (aktor audit aksi sistem): DITUTUP oleh K-1.**
- SOURCE A: `DB-Design-v1.5-Errata-FEAT.md` bagian 4: `actor_user_id` tetap NOT NULL; aksi SYSTEM pembayaran "diputuskan di FEAT-DOC-003".
- SOURCE B: Task Board FEAT-PAY-002: "Cara audit tanpa aktor ... mengikuti FEAT-DOC-001", sedangkan FEAT-DOC-001 menunda ke FEAT-DOC-003 (rujukan melingkar).
- Hasil: aktor = siswa pembayar. Catatan untuk FEAT-PAY-002: baris board itu perlu merujuk ke Contract Payment bagian 8, bukan FEAT-DOC-001.

**GAP-1 (refund): diterima pada v1 (K-7).** Tidak ada penanda refund pada pesanan dan tidak ada endpoint baca untuk event webhook yang ditolak (dibaca operator lewat database). FE-PAY-004 menampilkan pesanan dan menautkan ke pengurangan `premium_until` yang sudah ada.

**GAP-2 (CRUD paket): OPEN, perlu perapian board.** AC FEAT-PAY-001 butir (6) memasukkan CRUD paket oleh Super Admin ke lingkup, tetapi deskripsi FEAT-DOC-003 di board tidak menyebut `POST`/`PATCH /premium/plans`. Dokumen ini mencakupnya (bagian 3). Saran: perbarui deskripsi baris FEAT-DOC-003 di Task Board (dan tambahkan `docs/addendum/...Payment.md` dan Matrix revisi 2 ke kolom berkas).

**GAP-3 (tabel status HTTP §9): diterima.** Menambah baris 502 (gateway gagal) dan 503 (webhook, penyedia mengulang), serta lima kode domain baru (`plan_not_available`, `payment_gateway_error`, `invalid_signature`, `order_not_found`, `amount_mismatch`). Digabung ke API Contract v1.4.

**GAP-4 (Matrix): DITUTUP.** Baris #78 s/d #82 dan Business Rules #32 s/d #35 sudah ada di `Authorization_Matrix_ANAKTUMBUH_v5_4_DRAF_2.xlsx` (tetap berlabel v5.4 DRAF; ganti nama bila Pemilik ingin v5.5). Satu penyesuaian dari usulan awal: baris #82 (webhook) memakai `—` pada keempat role (bukan kewenangan role; legenda `—`), karena `PUBLIC` bukan nilai yang ada di legenda.

## Keputusan teknis yang saya ambil (mohon dikonfirmasi reviewer)

Body `POST /premium/orders` menolak field selain `plan_id` (422 `field_not_accepted`); paket tidak dipaginasi; kedaluwarsa dipersistenkan secara malas saat baca; verifikasi ke penyedia saat `GET /orders/{id}` (pesanan > 60 detik, interval 30 detik, batas waktu 3 detik, kegagalan tidak menjadi galat); event webhook dicatat hanya bila tanda tangan terverifikasi; payload mentah tidak disimpan; **baris event ditulis dalam transaksi yang sama dengan aktivasi** (inquiry gagal = 503 tanpa baris, supaya percobaan ulang penyedia tidak dianggap duplikat); kode respons webhook (401, 422, 503, 200); throttle 10 per menit per akun dan 120 per menit per IP; `price_idr` minimum 1 (batas penyedia diperiksa saat membuat transaksi); penguncian pesanan lalu siswa; `price_idr` dan `amount_idr` bertipe `bigint`.

## Langkah berikutnya

1. Orang 1 mereview ketiga berkas dan mencatat hasilnya di sini (AC butir 4).
2. Pemilik menandatangani keputusan (bersama bagian 5 sampai 7 SoT-Amendment) dan merapikan deskripsi board (GAP-2).
3. Setelah DONE: FEAT-PAY-001 (Orang 2), lalu FEAT-PAY-002 (Orang 1). FEAT-PAY-004 tetap menunggu DF-22.
