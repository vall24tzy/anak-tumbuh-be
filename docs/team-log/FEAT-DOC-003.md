# FEAT-DOC-003 — Laporan (kontrak dan skema pembayaran premium mandiri)

**Status:** DRAF 5 Des 2026, **revisi 3** (Orang 2); dasar revisi 2 (commit `ef4fadf`). Review Orang 1 atas revisi 1 (commit `82552de`) dan review ulang atas revisi 2 (commit `ef4fadf`) sudah masuk; revisi 3 memuat **T-2b**, **N-1**, **N-2**, **C-1**, **C-2**, **C-9**, serta lima keputusan Pemilik (pembeda `fake`, pesanan `paid` yang menerima webhook lagi, penamaan **KP-1 s/d KP-8**, SoT-Amendment bagian 8 dan 9, database pengujian terpisah). **Revisi 3 belum diperiksa ulang Orang 1.** Keputusan KP-1 sampai KP-8 dijawab Pemilik 5 Des 2026 (tanda tangan tertulis tetap di Pemilik, bagian 5 sampai 9 SoT-Amendment). Kode pembayaran (FEAT-PAY-001 dan seterusnya) **belum boleh dimulai** sebelum task ini DONE. Tidak ada PHP atau PostgreSQL yang dijalankan; ini revisi dokumen.
**Berkas:** `API-Contract-v1.3-Addendum-FEAT-Payment.md` (endpoint, status pesanan, webhook, aktivasi, audit, galat, kontrak adapter, test acuan), `DB-Design-v1.5-Errata-FEAT-Payment.md` (tabel `premium_plans`, `premium_orders`, `payment_webhook_events`; tanpa perubahan skema tabel lama), `Authorization_Matrix_ANAKTUMBUH_v5_4_DRAF_2.xlsx` (baris #78 s/d #82, Business Rules #32 s/d #35, Role Summary, Changelog; baris #1 s/d #77 tidak berubah), dan **bagian 9** `SoT-Amendment-FEAT-DF01-DF22.md` (keputusan pembayaran).
**Tidak bergantung penyedia (DF-22):** semua hal spesifik penyedia ada di balik interface `PaymentGateway` (FEAT-PAY-004). **Uang sungguhan tetap menunggu DF-20** (D-32, D-33).

## Cakupan terhadap AC board

| AC | Status | Letak |
|---|---|---|
| (1) Tiap endpoint memuat path, role, request, response, galat, contoh | Terpenuhi | Contract Payment bagian 3 s/d 4.5 dan 7 |
| (2) Alur status pesanan; webhook ganda, terlambat, dan nominal salah | Terpenuhi | bagian 5, 7.1, 7.2 |
| (3) Refund manual dan riwayat (DF-21), paket dan harga (DF-17), field tak bergantung penyedia | Terpenuhi | bagian 1, 3, 4, 11 |
| (4) Review Orang 1 tercatat | **Terpenuhi** (review dan review ulang tercatat di bawah; revisi 3 menunggu diperiksa ulang) | bagian "Review silang Orang 1" dan "Review ulang Orang 1" |
| (5) Konflik antar-SoT dilaporkan, bukan diputuskan diam-diam | Terpenuhi | laporan ini |

## Keputusan Pemilik (5 Des 2026)

| ID | Keputusan |
|---|---|
| KP-1 | Aktor audit aksi SYSTEM = siswa pembayar; `actor_user_id` tetap NOT NULL; aksi `premium_order_paid`. |
| KP-2 | Pesanan `pending` berlaku 24 jam (konfigurasi `PAYMENT_ORDER_TTL_MINUTES`). |
| KP-3 | Uang yang benar-benar masuk (penyedia mengonfirmasi paid, nominal cocok) selalu diaktifkan, juga untuk pesanan `expired` atau `failed`. |
| KP-4 | Durasi dalam hari tetap (`duration_days`; mis. 30 dan 365), bukan bulan kalender. |
| KP-5 | Pesanan `pending` kedua untuk paket yang sama mengembalikan pesanan yang ada (200). |
| KP-6 | Siswa yang sudah premium lewat kelas atau sekolah boleh membeli (memperpanjang tingkat siswa). |
| KP-7 | Tidak ada penanda refund pada pesanan di v1; refund hanya lewat pengurangan `premium_until` oleh Super Admin. |
| KP-8 | Perubahan paket oleh Super Admin diaudit (`premium_plan_create`, `premium_plan_update`). |

Keputusan tambahan Pemilik untuk revisi 3 (masuk SoT-Amendment bagian 9 sebagai butir tambahan): **pembeda `fake` memakai `PAYMENT_FAKE_ENABLED`** (usulan Orang 1, T-2b), bukan `APP_ENV`; **pesanan `paid` yang menerima webhook `paid` lagi** dicatat `ignored`, dijawab 200, tanpa inquiry dan tanpa memperpanjang (pilihan A); **database pengujian terpisah dari database sebenarnya**; **penamaan KP-1 s/d KP-8** menggantikan K-1 s/d K-8 milik FEAT-DOC-003 (K-1 s/d K-4 milik FEAT-DOC-001 tetap, SoT-Amendment bagian 6); bagian 8 SoT-Amendment (kunci `FOR UPDATE` kartu QR sekelas) sudah disahkan.

## Review silang Orang 1 (revisi 1, cabang `feat/doc-003`, commit `82552de`)

**Hasil: OK dengan tiga koreksi yang menahan DONE (T-1, T-2, T-3) dan sembilan catatan yang tidak menahan (C-1 s/d C-9).** Dibaca penuh; Matrix dicocokkan dengan Contract baris demi baris (peran, scope, isi Business Rules: konsisten). Batas: pembacaan dokumen, tanpa kode dan tanpa penyedia nyata (DF-22). Review Orang 1 selesai 5 Des 2026.

| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Urutan pemrosesan webhook (7.1, 7.2) | **Ada celah.** T-1 (menahan), C-1, C-2. Baris event dalam transaksi yang sama dengan aktivasi dan 503 tanpa baris untuk inquiry gagal: benar. |
| 2 | Idempotensi dan penguncian | **OK.** Kunci `(gateway, event_id)`, urutan kunci pesanan lalu siswa, `paid` tidak turun, KP-3: konsisten. Catatan C-2 dan C-8. |
| 3 | Skema | **OK.** Indeks unik parsial, kedaluwarsa malas, `bigint`: benar. Saran pengerasan di C-8. |
| 4 | Audit aksi sistem (KP-1) | **OK.** Aktor = siswa pembayar, `audit_logs` tidak berubah; konsisten dengan errata FEAT. |
| 5 | Kode galat dan status HTTP baru | **OK dengan catatan** C-5 dan C-9. |
| 6 | Daftar keputusan teknis | **Dikonfirmasi** dengan catatan. |
| 7 | Keamanan webhook publik | **Menahan:** T-2. |
| 8 | Invariant "tidak ada pesanan `pending` tanpa `payment_url`" | **Menahan:** T-3. |

(Tabel disalin dari bagian 1 `FEAT-DOC-003-review-Orang1.md`; penamaan K diganti KP sesuai keputusan Pemilik.)

## Review ulang Orang 1 (revisi 2, commit `ef4fadf`)

**Hasil: T-1 dan T-3 tertutup. T-2 tertutup sebagian dan ada satu koreksi baru yang menahan (T-2b). FEAT-DOC-003 belum bisa DONE sampai T-2b diselesaikan.** Pembacaan dokumen saja; diff terhadap `82552de` dan pemeriksaan `APP_ENV` pada repo (`origin/deploy/vercel-pilot`).

| # | Koreksi | Hasil |
|---|---|---|
| 1 | T-1: inquiry yang tidak mengonfirmasi `paid` | **Tertutup.** 7.1 butir 7: (a) paid dan nominal sama lanjut aktivasi; (b) paid tetapi nominal beda = satu-satunya penolakan permanen (`rejected_inquiry_mismatch`, 422); (c) inquiry gagal atau belum paid = 503 tanpa mencatat event. Test bagian 13 diperbarui. Errata: arti `rejected_inquiry_mismatch` dipersempit dan konsisten. |
| 2 | T-2: `FakeGateway` pada webhook publik | **Sebagian.** HMAC-SHA256 atas body mentah, `hash_equals`, rahasia kosong menolak semua event, test, dan `.env.example` benar. **Pengaman "fake dilarang bila `APP_ENV=production`" tidak bekerja:** lihat T-2b. |
| 3 | T-3: pesanan `pending` tanpa `payment_url` | **Tertutup, dengan dua catatan kecil.** Pesanan yang ada tanpa URL memanggil `createTransaction` lagi; `createTransaction` idempoten per `gatewayOrderId` (kewajiban adapter, test kontrak); penolakan permanen = `failed` + 422, kegagalan sementara = tetap `pending` + 502 dan dipulihkan POST berikutnya, atau `expired`. Errata: `payment_url` nullable sementara, `failure_reason = gateway_rejected`: konsisten. Catatan N-1 dan N-2 di bawah. |
| 4 | Pecahan detik | **OK.** T, `premium_until`, `activated_from`, `activated_until` selalu detik penuh; penambahan hari kalender UTC. |

**Revisi T-3 sengaja berbeda dari usulan awal Orang 1** (usulan awal: `failed` + 502 bila `createTransaction` gagal). Alasannya, menandai `failed` saat kegagalan sementara bisa membuat transaksi yatim yang nanti dibayar (bertentangan dengan KP-3), sedangkan pesanan tetap `pending` dan dipulihkan lewat POST berikutnya lebih aman. **Orang 1 menyetujui revisi ini** (review ulang, butir 3).

(Tabel disalin dari bagian 1 `FEAT-DOC-003-review-ulang-Orang1.md`; penamaan K diganti KP.)

## Penanganan pada revisi 3

| Butir | Isi | Penanganan |
|---|---|---|
| **T-2b** | Pengaman `fake` memakai `APP_ENV=production`, padahal Preview juga `production` (`Dockerfile.vercel`, `docs/ops/vercel-deploy.md`, `docs/ops/security-001-env.md`). | Contract bagian 10, 11, 13: `fake` hanya dilayani bila `PAYMENT_GATEWAY=fake` **dan** `PAYMENT_FAKE_ENABLED=true` **dan** `PAYMENT_FAKE_WEBHOOK_SECRET` terisi; selain itu pesanan dan webhook **503 `payment_gateway_error`** (`reason = fake_disabled`) tanpa efek; tidak ada rujukan `APP_ENV` sebagai pembeda. `PAYMENT_FAKE_ENABLED` hanya di scope Preview Vercel; runbook FEAT-RELEASE-001 memeriksa Production tidak memuatnya dan tidak memuat `PAYMENT_GATEWAY=fake`, dan Preview tidak menunjuk database Production begitu uang sungguhan masuk; `.env.example` hanya nilai lokal (rahasia kosong, flag tidak dicantumkan). Tiga test menggantikan test `APP_ENV`: tanpa flag 503 (pesanan dan webhook); flag dan rahasia kosong 401; flag, rahasia, dan tanda tangan benar diproses. |
| **N-1** | Pesanan dicari lewat `gatewayOrderId` tanpa mensyaratkan `payment_url`. | 7.1 butir 4 (satu kalimat) dan satu test di bagian 13. |
| **N-2** | Batas klasifikasi penolakan permanen dan sementara. | Bagian 11: penolakan permanen = 4xx validasi atas transaksi itu; sementara = timeout, 5xx, jaringan, serta 401, 403, 429 dari penyedia; kunci server yang salah membuat pesanan tetap `pending` dengan 502 sampai `expires_at`; test kontrak adapter untuk kedua jalur (`FakeGateway` dan adapter nyata). |
| **C-1** | Pencocokan nominal berlaku untuk semua status. | 7.1 butir 5: hanya wajib untuk `paid`; `amountIdr` boleh kosong untuk `failed`, `expired`, `pending`. Errata: `payment_webhook_events.amount_idr` sudah nullable (skema tidak berubah). |
| **C-2** | Pesanan `paid` yang menerima webhook `paid` lagi memicu inquiry. | **Pilihan A (Pemilik):** langkah baru 7.1 butir 4a (sebelum pencocokan nominal): event `ignored`, 200, tanpa inquiry dan tanpa memperpanjang. 7.2 butir 1 tetap untuk balapan dua webhook bersamaan (`duplicate`). Test di bagian 13. Errata: arti `ignored` ditegaskan. |
| **C-9** | Kode `amount_mismatch` dipakai untuk status inquiry yang belum paid. | Bagian 9: `amount_mismatch` dipersempit menjadi "nominal tidak cocok" (`reason` = `webhook_amount` atau `inquiry_amount`); status inquiry belum paid = **503 `payment_gateway_error`** (`reason` = `inquiry_failed` atau `inquiry_not_paid`). |
| Penamaan | K-1 s/d K-8 FEAT-DOC-003 | Diganti **KP-1 s/d KP-8** di Contract Payment, errata DB, laporan ini, dan Matrix (kolom Catatan baris #78 s/d #82, Business Rules #32 s/d #35, Changelog). K-1 s/d K-4 milik FEAT-DOC-001 dan Business Rule #31 tidak diubah. |

**Catatan C-1 s/d C-9 sebagai AC tambahan FEAT-PAY-001 dan FEAT-PAY-002** (dari review Orang 1; C-1, C-2, dan C-9 sudah dikerjakan di revisi 3; **C-3 sampai C-8 menyusul sebagai AC**):

| Catatan | Isi | Disposisi |
|---|---|---|
| C-1 | Pencocokan nominal hanya untuk `paid`; `amountIdr` boleh kosong untuk status lain. | **Dikerjakan di revisi 3** (7.1 butir 5; errata). |
| C-2 | Pesanan sudah `paid`: catat `ignored`, 200, tanpa inquiry. | **Dikerjakan di revisi 3** (7.1 butir 4a; pilihan A). |
| C-3 | Verifikasi saat baca (4.3): isi `gateway_checked_at` juga saat inquiry gagal; tulis eksplisit bahwa `expired` dan `failed` tidak diverifikasi ulang (batas yang diterima). | **AC tambahan FEAT-PAY-001.** |
| C-4 | Kontrak adapter (11): status di luar empat nilai (refund, chargeback, tidak dikenal) dipetakan ke `pending` (`ignored`); nominal bukan bilangan bulat ditolak, bukan dibulatkan; webhook hanya mencocokkan pesanan dengan `gateway` yang sama dengan adapter penerima. | **AC tambahan FEAT-PAY-001 dan FEAT-PAY-002** (test kontrak adapter). |
| C-5 | Batas ukuran body webhook (7.1): tentukan status HTTP (usulan Orang 1: 413 atau 400 `bad_request` yang sudah ada) dan periksa sebelum verifikasi. | **AC tambahan FEAT-PAY-002.** |
| C-6 | Throttle per IP bergantung `TRUSTED_PROXIES` di Vercel; buktikan di Preview. | **AC tambahan** (bukti di FEAT-TEST-001, seperti limiter QR). |
| C-7 | `price_idr` minimum: validasi saat paket dibuat atau diubah memakai konfigurasi batas minimum, bukan baru gagal saat membuat transaksi. | **AC tambahan FEAT-PAY-001.** |
| C-8 | Pengerasan dan test: (a) perpindahan status selain aktivasi memakai `UPDATE ... WHERE id = ? AND status = 'pending'`; (b) CHECK opsional `status <> 'paid' OR (paid_at IS NOT NULL AND activated_until IS NOT NULL)`; (c) test `DB::listen` untuk urutan kunci pesanan lalu siswa dan satu uji manual dua permintaan serentak, dicatat di team log FEAT-PAY-002; (d) test untuk T-1, T-2, T-3, C-1, C-2, C-4, C-5. | **AC tambahan FEAT-PAY-001 dan FEAT-PAY-002.** |
| C-9 | Kode `amount_mismatch` menyesatkan untuk status inquiry yang belum paid. | **Dikerjakan di revisi 3** (bagian 9). |

**Pemeriksaan dari reviewer Claude (rencana):** DF-16 (halaman bayar milik penyedia; tanpa data kartu atau kontak pembayar: Contract Payment bagian 1 dan 10, errata DB bagian 1.2), DF-17 (dua paket dan harga di tabel yang diubah Super Admin: bagian 3), DF-19 (aktif otomatis setelah bayar, berhenti otomatis, tanpa perpanjangan otomatis, bayar lagi menambah dari akhir masa lama: bagian 6 dan 7.2), DF-21 (refund manual, KP-7: bagian 1 dan 15), pemotongan ke detik penuh pada rumus perpanjangan (bagian 2 dan 7.2), aksi SYSTEM pada `audit_logs.actor_user_id NOT NULL` (KP-1: bagian 8), dan kebijakan idempotensi webhook (bagian 7.1 dan 7.2; errata DB bagian 1.3).

**Selaras dengan Task Board v1.9:** path pada deskripsi board (`GET /premium/plans`, `POST /premium/orders`, `GET /premium/orders` dan `/{id}`, `POST /webhooks/payment`, `POST` dan `PATCH /premium/plans`) sesuai dengan Contract Payment. Board menyebut "daftar pembayaran untuk Super Admin"; di Contract Payment itu **bukan endpoint terpisah**, melainkan `GET /premium/orders` yang berlingkup role (Super Admin melihat semua, dengan filter). Rujukan "K-1 FEAT-DOC-003" pada baris FEAT-PAY-002 diganti Peninjau menjadi KP-1 di board v2.0 (board bukan tugas saya).

## Konflik dan gap antar-SoT

**CONFLICT-1 (aktor audit aksi sistem): DITUTUP oleh KP-1; rujukan board diperbaiki di v1.9.**
- SOURCE A: `DB-Design-v1.5-Errata-FEAT.md` bagian 4: `actor_user_id` tetap NOT NULL; aksi SYSTEM pembayaran "diputuskan di FEAT-DOC-003".
- SOURCE B: Task Board FEAT-PAY-002: "Cara audit tanpa aktor ... mengikuti FEAT-DOC-001", sedangkan FEAT-DOC-001 menunda ke FEAT-DOC-003 (rujukan melingkar).
- Hasil: aktor = siswa pembayar. Baris board FEAT-PAY-002 kini merujuk ke Contract Payment bagian 8 (v1.9).

**GAP-1 (refund): diterima pada v1 (KP-7).** Tidak ada penanda refund pada pesanan dan tidak ada endpoint baca untuk event webhook yang ditolak (dibaca operator lewat database). FE-PAY-004 menampilkan pesanan dan menautkan ke pengurangan `premium_until` yang sudah ada.

**GAP-2 (CRUD paket): DITUTUP oleh Task Board v1.9.** Deskripsi dan AC baris FEAT-DOC-003 kini menyebut `POST` dan `PATCH /premium/plans`.

**GAP-3 (tabel status HTTP §9): diterima.** Menambah baris 502 (gateway gagal sementara), 503 (webhook: `fake` tidak dilayani, inquiry gagal atau belum paid; penyedia mengulang), dan lima kode domain baru (`plan_not_available`, `payment_gateway_error`, `invalid_signature`, `order_not_found`, `amount_mismatch`). Digabung ke API Contract v1.4.

**GAP-4 (Matrix): DITUTUP.** Baris #78 s/d #82 dan Business Rules #32 s/d #35 ada di `Authorization_Matrix_ANAKTUMBUH_v5_4_DRAF_2.xlsx` (tetap berlabel v5.4 DRAF). Baris #82 (webhook) memakai `—` pada keempat role (bukan kewenangan role; legenda `—`), karena `PUBLIC` bukan nilai yang ada di legenda.

## Keputusan teknis yang saya ambil (mohon dikonfirmasi reviewer)

Body `POST /premium/orders` menolak field selain `plan_id` (422 `field_not_accepted`); paket tidak dipaginasi; kedaluwarsa dipersistenkan secara malas saat baca; verifikasi ke penyedia saat `GET /orders/{id}` (pesanan > 60 detik, interval 30 detik, batas waktu 3 detik, kegagalan tidak menjadi galat); event webhook dicatat hanya bila tanda tangan terverifikasi; payload mentah tidak disimpan; **baris event ditulis dalam transaksi yang sama dengan aktivasi** (inquiry gagal atau belum paid = 503 tanpa baris, supaya percobaan ulang penyedia tidak dianggap duplikat); kode respons webhook (401, 422, 503, 200); throttle 10 per menit per akun dan 120 per menit per IP; `price_idr` minimum 1 (batas penyedia diperiksa saat membuat transaksi); penguncian pesanan lalu siswa; `price_idr` dan `amount_idr` bertipe `bigint`; kegagalan sementara membuat transaksi (jaringan, timeout, 5xx, 401, 403, 429) membiarkan pesanan `pending` tanpa URL dan memulihkannya lewat POST berikutnya, penolakan permanen (4xx validasi atas transaksi itu) menandai `failed` (422); `FakeGateway` bertanda tangan HMAC dan hanya dilayani bila `PAYMENT_GATEWAY=fake`, `PAYMENT_FAKE_ENABLED=true`, dan rahasia terisi (revisi 3; `APP_ENV` bukan pembeda).

## Langkah berikutnya

1. Orang 1 memeriksa ulang revisi 3 (T-2b, N-1, N-2, C-1, C-2, C-9, penamaan KP); Claude peninjau memeriksa konsistensi (daftar di atas) dan memperbarui Task Board (v2.0).
2. Pemilik menandatangani keputusan: KP-1 s/d KP-8 dan butir tambahan (bagian 9 SoT-Amendment), bersama bagian 5 sampai 8 yang sudah ada.
3. Setelah DONE: FEAT-PAY-001 (Orang 2), lalu FEAT-PAY-002 (Orang 1); C-3 s/d C-8 masuk AC keduanya. FEAT-PAY-004 tetap menunggu DF-22.
