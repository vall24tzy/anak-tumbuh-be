# FEAT-REVIEW-001 — Hasil pemeriksaan pembanding FEAT-PAY-001 dan FEAT-PAY-002

**Tanggal:** 13 Des 2026 · **Pemeriksa:** Claude (akun pembanding), atas permintaan pengembang backend (satu orang, sekaligus pemilik proyek) · **Sifat:** pembacaan kode ditambah test pembanding di sandbox. Bukan validasi lokal.

## Ruang lingkup

Catatan ini adalah **hasil pemeriksaan pembanding untuk FEAT-PAY-001 dan FEAT-PAY-002 saja** (termasuk keamanan webhook), sebagai bagian dari FEAT-REVIEW-001. Catatan ini **tidak menyatakan seluruh FEAT-REVIEW-001 selesai.** FEAT-PAY-004, integrasi Midtrans, dan pengujian di Preview adalah pekerjaan terpisah dan tidak tercakup di sini.

## Dasar pemeriksaan (cabang dan commit)

| Berkas / cabang | Commit yang diperiksa | Head aktual saat dicatat | Keterangan |
|---|---|---|---|
| PAY-001: `feat/pay-001` | `c3b0aa9` | `c3b0aa9` | Basis cabang: `feat/prem-001`. Memuat commit `c3b0aa9` (pesan commit: "N-1 test balapan dan update payment_url, N-2 batas minimum saat transaksi dibuat"), termasuk `min_amount_idr`. Label N-1 dan N-2 di sini adalah label pesan commit itu dan **berbeda** dari N-1 dan N-2 pada review FEAT-DOC-003 yang dirujuk di tabel review. |
| PAY-002: `feat/pay-002` | `6ab900d` (kode dan test yang dibaca dan dijalankan) | `ed06979` | `ed06979` hanya menambah 2 baris di `docs/team-log/FEAT-PAY-002.md`. Kode, route, config, migration, test, dan composer **identik** dengan `6ab900d` (dibuktikan dengan `git diff`). |
| Contract Payment: `feat/doc-003` | `d414ece` | `36ef6c1` | Commit sesudahnya hanya mengubah `docs/team-log/FEAT-DOC-003.md`; kontrak tidak berubah. |
| Matrix dan SoT | Matrix v5.4 DRAF_2 baris #78 sampai #82; `SoT-Amendment-FEAT-DF01-DF22.md` bagian 9 dan 11 | | |

**Hubungan PAY-001 dan PAY-002:** `feat/pay-002` berangkat dari `17bb077` dan **belum mengandung kode PAY-001 dari `c3b0aa9`**. `17bb077` adalah leluhur kedua cabang. Commit `ed06979` hanya memperbarui team log (menegaskan bahwa hasil test lokal PAY-002 berbasis `17bb077`, bukan gabungan dengan `c3b0aa9`); itu **bukan** integrasi kode PAY-001 ke PAY-002.

## Hasil dan status integrasi

- **Pemeriksaan pembanding selesai untuk ruang lingkup PAY-001 dan PAY-002.**
- **Tidak ada temuan pemblokir.** Kesimpulan ini **hanya berlaku untuk ruang lingkup pemeriksaan ini**; ini bukan jaminan bahwa seluruh sistem pembayaran siap produksi.
- Pemeriksaan PAY-001 dan PAY-002 konsisten dengan Contract Payment revisi 3, SoT-Amendment FEAT bagian 9 dan 11, dan Matrix #78 sampai #82 yang diperiksa, untuk butir yang tersedia di masing-masing cabang (batas minimum `min_amount_idr` hanya ada di PAY-001, lihat butir 3b).
- **Belum ada merge aktual** `feat/pay-002` dengan `c3b0aa9`. Prediksi `git merge-tree` menunjukkan bersih (hanya `config/payment.php` yang diubah kedua sisi, tergabung otomatis).
- **Belum ada verifikasi hasil pengujian pada cabang gabungan di komputer lokal.**
- Risiko yang masih menunggu Preview dan FEAT-PAY-004 dicatat sebagai tindak lanjut (bagian di bawah), bukan sebagai pemblokir untuk pemeriksaan ini.

## Hasil pengujian (tiga hasil terpisah, jangan dicampur)

| # | Hasil | Angka | Asal dan batasnya |
|---|---|---|---|
| 1 | **PAY-002, lokal** | 854 passed | Dikutip dari team log PAY-002 (berbasis `17bb077`). Merupakan hasil pengujian lokal yang dilaporkan pengembang. Tidak dijalankan atau diverifikasi secara independen oleh pemeriksa. |
| 2 | **PAY-002, sandbox** (`6ab900d`) | 846 passed, 8 gagal (5407 assertions); total 854 | Pembanding saja. Delapan yang gagal adalah test lingkungan sandbox (`Deploy\TrustedProxies*Test` dan `Security\EnforceHttpsTest`), **bukan test yang lulus** dan bukan kegagalan kode. Pada folder `tests/Feature/Payment` sendiri: 100 passed (656 assertions). |
| 3 | **Pohon gabungan virtual** `feat/pay-002` + `c3b0aa9`, sandbox | 109 Payment tests passed, 699 assertions | Hanya folder `tests/Feature/Payment`, bukan suite penuh. Pohon dibuat dari hasil `git merge-tree` menjadi commit sementara tanpa referensi di folder sementara sandbox. **Ini hasil sandbox pada pohon gabungan virtual: bukan hasil pengujian lokal dan bukan bukti bahwa kedua cabang sudah di-merge.** Selisih 9 test terhadap hasil 2 berasal dari `PremiumOrderRaceAndMinimumTest`. |

Lingkungan sandbox: PHP 8.3.6, PostgreSQL 16, `vendor/` dari `composer.lock`. Tidak ada yang dijalankan terhadap penyedia pembayaran nyata.

## Tabel review

Hasil: Sesuai / Tidak sesuai / Tidak diperiksa. Rujukan baris untuk `feat/pay-002` pada `6ab900d`.

| # | Butir | Hasil | Bukti |
|---|---|---|---|
| 1 | HMAC-SHA256 atas body mentah, `hash_equals`, rahasia kosong menolak semua event; `fake` hanya dilayani bila `PAYMENT_GATEWAY=fake` DAN `PAYMENT_FAKE_ENABLED=true` DAN rahasia terisi, selain itu 503 (`fake_disabled`); event hanya dicatat bila tanda tangan terverifikasi | Sesuai | `FakeGateway.php:93-108`; `PaymentGatewayManager::gateway()`; controller meneruskan `getContent()`; verifikasi di `PaymentWebhookService.php:72`, penulisan DB pertama sesudahnya di `:104` |
| 2 | T-1: inquiry gagal atau bukan `paid` = 503 tanpa catat event; `paid` dengan nominal beda = satu-satunya penolakan permanen (`rejected_inquiry_mismatch`, 422); uang masuk selalu dapat diaktifkan lewat kiriman ulang (K-3) | Sesuai | `PaymentWebhookService.php:174-202` (503 di `:181`, `:187`, `:193`; penolakan permanen di `:196`) |
| 3a | T-3: pesanan `pending` tanpa `payment_url` dipulihkan pada POST berikutnya; `createTransaction` idempoten per `gatewayOrderId`; N-1 (review DOC-003): webhook untuk pesanan `pending` tanpa `payment_url` tetap diproses; penolakan permanen oleh penyedia = pesanan `failed` + 422, kegagalan sementara = tetap `pending` + 502 (pada `FakeGateway`, dua jalur) | Sesuai (PAY-002, `6ab900d`) | `PremiumOrderService.php:72`, `:130-169`; `FakeGateway.php:66`, `:82-86`; pencarian pesanan webhook tanpa syarat URL di `PaymentWebhookService.php:98-101`; test `pesanan_pending_tanpa_payment_url_tetap_diproses_N1`, `create_transaction_idempoten_per_gateway_order_id`, `create_transaction_klasifikasi_kegagalan_permanen_dan_sementara` |
| 3b | Batas minimum nominal saat transaksi dibuat (`min_amount_idr`, "C-7 / N-2" pada `c3b0aa9`), refaktor `rejectPermanently`, dan test balapan serta pembaruan `payment_url` ("N-1" pada `c3b0aa9`) | PAY-001 (`c3b0aa9`): Sesuai. PAY-002 (`6ab900d`): **tidak tersedia, tidak dinilai** | `c3b0aa9:PremiumOrderService.php:135`, `c3b0aa9:config/payment.php:20`. Pada `6ab900d`, `git grep min_amount` di `app` dan `config` tidak menemukan apa pun; yang ada di PAY-002 hanya validasi `price_idr` min:1 saat paket dibuat (`CreatePremiumPlanRequest.php:24`). `PremiumOrderRaceAndMinimumTest` hanya ada di `c3b0aa9`; test itu hanya ikut terhitung pada pohon gabungan virtual (sandbox), bukan pada PAY-002 |
| 3c | Klasifikasi respons penyedia: 401, 403, dan 429 = kegagalan sementara (502, pesanan tetap `pending`); 4xx validasi atas transaksi itu = penolakan permanen | **Belum diverifikasi terhadap adapter penyedia nyata** | Adapter penyedia nyata belum tersedia. Klasifikasi ini **wajib diuji saat FEAT-PAY-004**. Yang ada dan sudah diperiksa hanya dua jalur (permanen dan sementara) pada `FakeGateway` (lihat 3a) |
| 4 | C-1, C-2, C-4, C-5, C-6, C-8, C-9 (C-7 dinilai terpisah di butir 3b) | Sesuai | Nominal hanya untuk `paid` (`:120`); `paid` sudah = `ignored` tanpa inquiry (`:113-118`); status asing ke `pending` dan nominal pecahan ditolak (`FakeGateway.php:124-138`); body > 64 KB = 400 `bad_request` (`:49-59`); throttle per `ip:`; UPDATE bersyarat (`applyTerminal :150`, aktivasi `:57-70`); kunci pesanan lalu siswa (`PremiumActivationService.php:45`, `:51`); test `aktivasi_mengunci_pesanan_lalu_siswa...` |
| 5 | Aktivasi: dari akhir masa lama bila masih aktif, detik penuh, aktor audit = siswa pembayar, idempoten | Sesuai | `PremiumActivationService.php:53-55`, `:94`; test `perpanjangan_dari_akhir_masa_lama...` dan `webhook_yang_sama_dua_kali...` |
| 6 | Tanpa payload mentah, tanda tangan, rahasia gateway, atau `qr_payload` di log; tanpa dependensi composer baru; throttle webhook bukan bucket `anon` | Sesuai | Seluruh `Log::` di kode payment hanya memuat kode gateway dan `order_id`; `composer.json` dan `composer.lock` tidak berubah; limiter `'ip:' . $request->ip()` |
| 7 | Daftar 14 butir internal di log PAY-002 | Sesuai untuk butir 1 sampai 13; butir 14 jujur ditulis "belum terbukti" | Dicocokkan satu per satu dengan kode |
| 8 | Jumlah test | Lihat bagian "Hasil pengujian" | Tiga hasil dipisahkan di bagian itu; tidak diulang di sini |
| 9 | Matrix #78 sampai #82 | Sesuai | #78 `role:student,super_admin`; #79 hanya Super Admin, tanpa DELETE; #80 hanya Student, field selain `plan_id` ditolak 422, throttle 10 per menit per akun lewat middleware khusus setelah `jwt` dan `role`; #81 pesanan siswa lain 404 dan Student tidak melihat `gateway_*`; #82 publik tanpa JWT |

## Tindak lanjut (bukan pemblokir untuk pemeriksaan ini)

| # | Hal | Menunggu | Catatan |
|---|---|---|---|
| 1 | Klasifikasi 401, 403, dan 429 dari penyedia = kegagalan sementara (502, pesanan tetap `pending`) | FEAT-PAY-004 | `FakeGateway` hanya punya dua jalur (permanen dan sementara). Test kontrak adapter wajib mencakup ketiga respons tersebut saat adapter nyata ditulis. |
| 2 | Syarat untuk adapter nyata | FEAT-PAY-004 | Timeout 3 detik (`gateway_timeout_seconds` ada di config tetapi `FakeGateway` tidak memakainya); `hash_equals` atas body mentah; inquiry `paid` wajib membawa nominal (tanpa nominal sudah diperlakukan sebagai gagal). `PAYMENT_MIN_AMOUNT_IDR` (hanya ada di `c3b0aa9`/PAY-001, belum di PAY-002) masih bernilai awal 1; isi dengan batas penyedia yang sudah diverifikasi. |
| 3 | Throttle webhook per IP bergantung `TRUSTED_PROXIES` di Vercel (butir 14 log PAY-002) | Preview (FEAT-TEST-001 L3) | Belum terbukti. |
| 4 | Dua webhook serentak sungguhan | Preview (FEAT-TEST-001 L2) | Baru terbukti urutan kunci (`DB::listen`) dan simulasi bentrok kunci unik. |
| 5 | Cache `FakeGateway` konsisten antar-request di Preview (cache `database`) | Preview (FEAT-TEST-001 L4) | Belum diuji di Preview. |
| 6 | Merge aktual `feat/pay-002` dengan `c3b0aa9`, lalu suite penuh di komputer lokal | Pengembang | Prediksi bersih; hasil sah hanya dari komputer pengembang. |
| 7 | Hal yang hanya informasi | Pemantauan | Tiap tanda tangan salah menulis satu `Log::warning` (dibatasi 120 per menit per IP); `GET /premium/orders` oleh Super Admin menjalankan satu UPDATE `expired` pada seluruh tabel (sesuai Contract bagian 6; pantau bila tabel membesar); pesanan `expired` dan `failed` tidak diperiksa ulang saat baca (C-3b, sudah diterima). |

## Batas pemeriksaan

- `PremiumPlanService` dan `UpdatePremiumPlanRequest` **belum diperiksa baris demi baris**; perilakunya hanya dicakup `PremiumPlanTest` (lulus di sandbox).
- **Belum ada adapter penyedia nyata** (FEAT-PAY-004), jadi tidak ada yang diuji terhadap Midtrans.
- Pemeriksa bukan pihak independen dari pengembang (peran tunggal). Catatan ini adalah pemeriksaan pembanding, **bukan persetujuan independen**.
