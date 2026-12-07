# FEAT-DOC-003 — Laporan (kontrak dan skema pembayaran premium mandiri)

**Status:** DRAF 5 Des 2026, **revisi 2** (Orang 2). Review silang Orang 1 (cabang `feat/doc-003`, commit `82552de`) sudah masuk: **OK dengan tiga koreksi yang menahan DONE (T-1, T-2, T-3) dan sembilan catatan yang tidak menahan (C-1 sampai C-9)**; ketiga koreksi sudah diterapkan pada revisi 2 dan **menunggu diperiksa ulang Orang 1**; catatan C-1 sampai C-9 belum saya terima (berkas review belum terunggah ke saya). Keputusan K-1 sampai K-8 dijawab Pemilik 5 Des 2026 (tanda tangan tertulis tetap di Pemilik). Kode pembayaran (FEAT-PAY-001 dan seterusnya) **belum boleh dimulai** sebelum task ini DONE.
**Berkas:** `API-Contract-v1.3-Addendum-FEAT-Payment.md` (endpoint, status pesanan, webhook, aktivasi, audit, galat, test acuan), `DB-Design-v1.5-Errata-FEAT-Payment.md` (tabel `premium_plans`, `premium_orders`, `payment_webhook_events`; tanpa perubahan skema tabel lama), `Authorization_Matrix_ANAKTUMBUH_v5_4_DRAF_2.xlsx` (baris #78 s/d #82, Business Rules #32 s/d #35, Role Summary, Changelog; baris #1 s/d #77 tidak berubah).
**Tidak bergantung penyedia (DF-22):** semua hal spesifik penyedia ada di balik interface `PaymentGateway` (FEAT-PAY-004). **Uang sungguhan tetap menunggu DF-20** (D-32, D-33).

## Cakupan terhadap AC board

| AC | Status | Letak |
|---|---|---|
| (1) Tiap endpoint memuat path, role, request, response, galat, contoh | Terpenuhi | Contract Payment bagian 3 s/d 4.5 dan 7 |
| (2) Alur status pesanan; webhook ganda, terlambat, dan nominal salah | Terpenuhi | bagian 5, 7.1, 7.2 |
| (3) Refund manual dan riwayat (DF-21), paket dan harga (DF-17), field tak bergantung penyedia | Terpenuhi | bagian 1, 3, 4, 11 |
| (4) Review Orang 1 tercatat | **Sebagian**: ringkasan di bawah; tabel review (bagian 1 berkas `FEAT-DOC-003-review-Orang1.md`) belum saya terima untuk ditempel | bagian "Review silang Orang 1" |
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

## Review silang Orang 1 (cabang `feat/doc-003`, commit `82552de`)

Hasil: **OK dengan tiga koreksi yang menahan DONE dan sembilan catatan yang tidak menahan.** Pembacaan dokumen saja (tanpa kode dan tanpa penyedia nyata, DF-22). Matrix #78 sampai #82 dan Business Rules #32 sampai #35 di `Authorization_Matrix_ANAKTUMBUH_v5_4_DRAF_2.xlsx` dicocokkan dengan Contract Payment bagian 15: **konsisten** (peran, scope, status, isi); ketiga koreksi tidak mengubah Matrix. Tanda tangan K-1 sampai K-8 tetap di Pemilik.

| Koreksi yang menahan | Isi | Penanganan pada revisi 2 |
|---|---|---|
| **T-1** | Webhook paid yang inquiry-nya tidak mengonfirmasi paid ditulis sebagai penolakan permanen (7.1 butir 7), sehingga kiriman ulang dianggap duplikat dan uang masuk tanpa aktivasi, bertentangan dengan K-3. | Bagian 7.1 butir 7 ditulis ulang: inquiry gagal **atau belum paid** dijawab **503 tanpa mencatat event**; hanya **paid dengan nominal berbeda** ditolak permanen (`rejected_inquiry_mismatch`, 422). Pesanan yang tidak pernah terkonfirmasi tetap `pending` dan dapat diaktifkan oleh verifikasi saat baca (4.3). Errata DB: arti `rejected_inquiry_mismatch` diperjelas. |
| **T-2** | `PAYMENT_GATEWAY=fake` pada webhook publik membuka premium gratis bila `FakeGateway` aktif di Preview atau produksi dan menerima event tanpa tanda tangan. | Bagian 10, 11, 13: `FakeGateway` **tetap memverifikasi HMAC-SHA256** (rahasia dari env `PAYMENT_FAKE_WEBHOOK_SECRET`; rahasia kosong = semua event ditolak); **`fake` dilarang bila `APP_ENV=production`**; runbook rilis memeriksa `PAYMENT_GATEWAY`; test diwajibkan. |
| **T-3** | Invariant "tidak ada pesanan pending tanpa `payment_url`" tidak terjamin (4.1 butir 3 sampai 5). | Bagian 4.1: `createTransaction` **idempoten per `gatewayOrderId`**; POST untuk pesanan `pending` tanpa URL mengulang pembuatan transaksi; kegagalan sementara membiarkan pesanan `pending` (502), penolakan permanen penyedia menandai `failed` (422); invariant ditulis ulang ("sementara, dipulihkan POST berikutnya atau berakhir `expired`"). Errata DB: `payment_url` boleh `NULL` sementara; `failure_reason` memakai `gateway_rejected`. |

Catatan C-1 sampai C-9: **belum saya terima** (berkas `FEAT-DOC-003-review-Orang1.md` belum diunggah ke saya). Tabel review bagian 1 berkas itu akan ditempel di sini (AC butir 4) setelah berkasnya ada. Revisi 2 belum memuat tindak lanjut catatan C-1 sampai C-9.

**Pemeriksaan dari reviewer Claude (rencana):** DF-16 (halaman bayar milik penyedia; tanpa data kartu atau kontak pembayar: Contract Payment bagian 1 dan 10, errata DB bagian 1.2), DF-17 (dua paket dan harga di tabel yang diubah Super Admin: bagian 3), DF-19 (aktif otomatis setelah bayar, berhenti otomatis, tanpa perpanjangan otomatis, bayar lagi menambah dari akhir masa lama: bagian 6 dan 7.2), DF-21 (refund manual, K-7: bagian 1 dan 15), pemotongan ke detik penuh pada rumus perpanjangan (bagian 2 dan 7.2, revisi 2), aksi SYSTEM pada `audit_logs.actor_user_id NOT NULL` (K-1: bagian 8), dan kebijakan idempotensi webhook (bagian 7.1 dan 7.2; errata DB bagian 1.3).

**Selaras dengan Task Board v1.9:** path pada deskripsi board (`GET /premium/plans`, `POST /premium/orders`, `GET /premium/orders` dan `/{id}`, `POST /webhooks/payment`, `POST` dan `PATCH /premium/plans`) sesuai dengan Contract Payment. Satu catatan bentuk: board menyebut "daftar pembayaran untuk Super Admin"; di Contract Payment itu **bukan endpoint terpisah**, melainkan `GET /premium/orders` yang berlingkup role (Super Admin melihat semua, dengan filter). Mohon perjelas di board bila perlu.

## Konflik dan gap antar-SoT

**CONFLICT-1 (aktor audit aksi sistem): DITUTUP oleh K-1; rujukan board diperbaiki di v1.9.**
- SOURCE A: `DB-Design-v1.5-Errata-FEAT.md` bagian 4: `actor_user_id` tetap NOT NULL; aksi SYSTEM pembayaran "diputuskan di FEAT-DOC-003".
- SOURCE B: Task Board FEAT-PAY-002: "Cara audit tanpa aktor ... mengikuti FEAT-DOC-001", sedangkan FEAT-DOC-001 menunda ke FEAT-DOC-003 (rujukan melingkar).
- Hasil: aktor = siswa pembayar. Baris board FEAT-PAY-002 kini merujuk ke Contract Payment bagian 8 (v1.9).

**GAP-1 (refund): diterima pada v1 (K-7).** Tidak ada penanda refund pada pesanan dan tidak ada endpoint baca untuk event webhook yang ditolak (dibaca operator lewat database). FE-PAY-004 menampilkan pesanan dan menautkan ke pengurangan `premium_until` yang sudah ada.

**GAP-2 (CRUD paket): DITUTUP oleh Task Board v1.9 (5 Des 2026).** AC FEAT-PAY-001 butir (6) memasukkan CRUD paket oleh Super Admin ke lingkup, tetapi deskripsi FEAT-DOC-003 di board tidak menyebut `POST`/`PATCH /premium/plans`. Dokumen ini mencakupnya (bagian 3). Deskripsi dan AC baris FEAT-DOC-003 di v1.9 kini menyebut `POST` dan `PATCH /premium/plans`; baris FEAT-PAY-002 kini merujuk audit tanpa aktor ke Contract Payment bagian 8 (K-1).

**GAP-3 (tabel status HTTP §9): diterima.** Menambah baris 502 (gateway gagal) dan 503 (webhook, penyedia mengulang), serta lima kode domain baru (`plan_not_available`, `payment_gateway_error`, `invalid_signature`, `order_not_found`, `amount_mismatch`). Digabung ke API Contract v1.4.

**GAP-4 (Matrix): DITUTUP.** Baris #78 s/d #82 dan Business Rules #32 s/d #35 sudah ada di `Authorization_Matrix_ANAKTUMBUH_v5_4_DRAF_2.xlsx` (tetap berlabel v5.4 DRAF; ganti nama bila Pemilik ingin v5.5). Satu penyesuaian dari usulan awal: baris #82 (webhook) memakai `—` pada keempat role (bukan kewenangan role; legenda `—`), karena `PUBLIC` bukan nilai yang ada di legenda.

## Keputusan teknis yang saya ambil (mohon dikonfirmasi reviewer)

Body `POST /premium/orders` menolak field selain `plan_id` (422 `field_not_accepted`); paket tidak dipaginasi; kedaluwarsa dipersistenkan secara malas saat baca; verifikasi ke penyedia saat `GET /orders/{id}` (pesanan > 60 detik, interval 30 detik, batas waktu 3 detik, kegagalan tidak menjadi galat); event webhook dicatat hanya bila tanda tangan terverifikasi; payload mentah tidak disimpan; **baris event ditulis dalam transaksi yang sama dengan aktivasi** (inquiry gagal = 503 tanpa baris, supaya percobaan ulang penyedia tidak dianggap duplikat); kode respons webhook (401, 422, 503, 200); throttle 10 per menit per akun dan 120 per menit per IP; `price_idr` minimum 1 (batas penyedia diperiksa saat membuat transaksi); penguncian pesanan lalu siswa; `price_idr` dan `amount_idr` bertipe `bigint`; **(revisi 2)** kegagalan sementara membuat transaksi membiarkan pesanan `pending` tanpa URL dan memulihkannya lewat POST berikutnya, penolakan permanen penyedia menandai `failed` (422); inquiry belum-paid dijawab 503; `FakeGateway` bertanda tangan HMAC dan dilarang di `APP_ENV=production` (di Preview hanya bila `APP_ENV` bukan `production` dan rahasia terisi; cara Preview ditandai perlu dikonfirmasi Pemilik).

## Langkah berikutnya

1. Pemilik mengunggah ke saya `FEAT-DOC-003-review-Orang1.md` (untuk menempel tabel review dan menangani C-1 sampai C-9).
2. Orang 1 memeriksa ulang revisi 2 (T-1, T-2, T-3); Claude peninjau memeriksa konsistensi (daftar di atas).
3. Pemilik menandatangani keputusan K-1 sampai K-8 (bersama bagian 5 sampai 7 SoT-Amendment) dan mengonfirmasi aturan `fake` di Preview.
4. Setelah DONE: FEAT-PAY-001 (Orang 2), lalu FEAT-PAY-002 (Orang 1). FEAT-PAY-004 tetap menunggu DF-22.
