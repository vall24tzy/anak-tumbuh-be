# Team log FEAT-PAY-001 — Paket, pesanan, dan checkout gateway

Tanggal: 10 Des 2026 · Pelaksana: Orang 1 (juga memegang peran Pemilik sejak 10 Des 2026) · Pemeriksa pembanding: Claude (pembacaan dan analisis statis; bukan eksekusi)
Cabang kerja: `feat/pay-001`, dibuat dari gabungan percobaan lokal `feat/audit-001` (d27c557) dan `feat/prem-001` (b4ac975), tanpa konflik. Catatan implementasi: `docs/addendum/FEAT-PAY-001.md`.

## Status

Hasil lokal pemilik (PHP 8.3.30), feat/pay-001 + perbaikan N-1/N-2: PremiumOrderRaceAndMinimumTest 9 passed (43 assertions); filter Payment 81 passed (514 assertions); suite penuh 835 passed, 0 gagal (5282 assertions). Hasil sandbox sebelumnya (827 passed + 8 test lingkungan) hanya pembanding. Review pembanding Claude: OK tanpa temuan menahan; N-1 (celah test balapan dan update payment_url) dan N-2 (C-7, batas minimum saat transaksi dibuat) sudah ditutup. Dua permintaan yang benar-benar serentak belum terbukti (uji manual di FEAT-TEST-001).

## Keputusan yang diambil di percakapan ini

| Keputusan             | Isi                                                                                                                                                                             |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Harga awal sementara  | `monthly` 30 hari Rp15.000; `yearly` 365 hari Rp150.000; bukan hardcoded dan bukan final; dikelola Super Admin lewat API                                                        |
| Pengelolaan paket     | Super Admin membuat, mengubah harga dan durasi, mengaktifkan/menonaktifkan; berlaku untuk pesanan baru; pesanan lama menyimpan salinan; Guru dan pengguna biasa tidak berwenang |
| Pilihan A (durasi)    | `duration_days` boleh diubah Super Admin (mengikuti Contract 3.3 yang sudah ditandatangani)                                                                                     |
| Rahasia kosong        | 503 `fake_disabled` (SoT bagian 9)                                                                                                                                              |
| Harga minimum         | 1 (Contract 3.2)                                                                                                                                                                |
| CHECK C-8b            | disetujui, kompatibel dengan aktivasi                                                                                                                                           |
| Batas PAY-001/PAY-002 | aktivasi di PAY-001; webhook dan `payment_webhook_events` di PAY-002                                                                                                            |
| Status FakeGateway    | di Cache                                                                                                                                                                        |

## Pemetaan Contract bagian 13 (PAY-001) ke test

| Butir Contract                                                                                                                 | Test                                                                                                                                                                            |
| ------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| paket: akses, `code` tetap, kode ganda, audit hanya bila berubah, perubahan harga tidak mengubah pesanan lama                  | `PremiumPlanTest`; `PremiumOrderCreateTest::perubahan_harga_paket_tidak_mengubah_pesanan_lama...`                                                                               |
| `POST`: hanya Student, `amount` ditolak, paket nonaktif, `plan_id` tidak ada                                                   | `PremiumOrderCreateTest` (akses, field_not_accepted, plan_not_available)                                                                                                        |
| permintaan ganda serentak = satu pesanan                                                                                       | **Sebagian.** Dua POST berurutan -> 200 dan satu pesanan; indeks unik dibuktikan langsung; balapan sungguhan: uji manual (bawah)                                                |
| pending kedaluwarsa tidak dipakai ulang                                                                                        | `pesanan_pending_lewat_expires_at_ditandai_expired...`                                                                                                                          |
| kegagalan sementara -> 502, pesanan pending tanpa URL, POST berikutnya idempoten, tanpa transaksi kedua                        | `kegagalan_sementara_502...`, `jawaban_penyedia_hilang...`                                                                                                                      |
| pesanan tanpa URL yang tidak pulih berakhir expired                                                                            | `pesanan_tanpa_url_yang_tidak_pulih_berakhir_expired`                                                                                                                           |
| penolakan permanen -> failed + 422                                                                                             | `penolakan_permanen_422...`                                                                                                                                                     |
| `createTransaction` idempoten pada test kontrak; klasifikasi adapter                                                           | `FakeGatewayContractTest`                                                                                                                                                       |
| throttle 429                                                                                                                   | `throttle_10_per_menit...`, `permintaan_401_dan_403_tidak_memakai_kuota_throttle`                                                                                               |
| `GET /orders`: milik sendiri/semua, filter, paginasi, expired tampil dan tersimpan, `payment_url` hanya pending, field Student | `PremiumOrderReadTest`                                                                                                                                                          |
| `GET /orders/{id}`: orang lain 404; verifikasi paid mengaktifkan sekali; gateway tidak terjangkau tidak galat                  | `PremiumOrderReadTest`                                                                                                                                                          |
| tidak ada rahasia di respons dan log; `$fillable` tanpa `premium_until`                                                        | `tidak_ada_rahasia_di_respons...` (respons), `premium_until_tidak_ada_di_fillable...`. **Log:** tidak ada test otomatis; kode hanya mencatat id pesanan (ditinjau, bukan diuji) |
| T-2b, tiga syarat `fake`                                                                                                       | `fake_tanpa_flag_aktif_atau_tanpa_rahasia_503...` (bagian webhook: PAY-002)                                                                                                     |
| C-3a (checked_at saat gagal), C-3b (expired/failed tidak diverifikasi ulang)                                                   | `inquiry_gagal_mengembalikan_status_tersimpan...`, `pesanan_expired_atau_failed_tidak_diverifikasi_ulang...`                                                                    |
| C-4 (status asing -> pending, nominal pecahan ditolak), C-1 (nominal boleh kosong non-paid)                                    | `FakeGatewayContractTest` (level adapter)                                                                                                                                       |
| C-8a (UPDATE bersyarat)                                                                                                        | Aktivasi: `pesanan_expired_dan_failed_bisa_diaktifkan...`, `aktivasi_kedua...duplicate`; **tidak ada test untuk setiap UPDATE bersyarat lain** (ditinjau di kode)               |
| C-8b (CHECK)                                                                                                                   | `check_pesanan_paid_wajib_punya_paid_at_dan_activated_until` (hanya PostgreSQL)                                                                                                 |
| aktivasi (7.2): from/until, KP-3, KP-1 audit, hook, detik penuh                                                                | `PremiumActivationTest`                                                                                                                                                         |

Tidak tercakup di PAY-001 (milik PAY-002): seluruh daftar webhook di Contract bagian 13.

## Tabel review (pemeriksaan pembanding oleh Claude, pembacaan statis)

| #   | Pemeriksaan                                                                                      | Hasil                                                                                                                                         |
| --- | ------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Sintaks 40 berkas PHP                                                                            | OK (parser PHP 8; bukan eksekusi)                                                                                                             |
| 2   | Endpoint, role, dan scope vs Contract 3, 4 dan Matrix #78 s/d #81                                | Sesuai. Student/Super Admin untuk baca, Super Admin untuk tulis paket, Student untuk POST pesanan, Headmaster/Teacher 403                     |
| 3   | Nominal selalu dari database; salinan paket pada pesanan; aktivasi memakai salinan               | Sesuai (diuji: `perubahan_harga...`, `hanya_tingkat_siswa...`)                                                                                |
| 4   | Urutan kunci pesanan lalu siswa; UPDATE bersyarat; satu UPDATE untuk status+paid*at+activated*\* | Sesuai Contract 7.2 dan C-8; keserentakan sungguhan belum diuji                                                                               |
| 5   | `payment_url` hanya saat pending; bentuk Student tanpa rujukan penyedia                          | Sesuai                                                                                                                                        |
| 6   | Penjaga `fake` (tiga syarat), 503 tanpa efek, tanpa `APP_ENV`                                    | Sesuai SoT bagian 9; gap G-1 (Contract memuat 401) dilaporkan                                                                                 |
| 7   | Skema vs errata DB 1.1, 1.2, 3                                                                   | Sesuai, ditambah CHECK C-8b (gap G-2)                                                                                                         |
| 8   | Pembatas `Cache::forever` FakeGateway pada Preview (cache database)                              | Perlu dicek manual: baris cache bertambah per transaksi uji; tidak berbahaya tetapi tidak dibersihkan                                         |
| 9   | Risiko yang belum terbukti                                                                       | Keserentakan POST, throttle di Preview (`TRUSTED_PROXIES` tidak relevan untuk kunci per akun), waktu respons ke Supabase: masuk FEAT-TEST-001 |

## Uji manual yang tersisa (tidak dapat dibuktikan di `RefreshDatabase`)

1. **POST serentak**: dengan token Student yang sama kirim dua `POST /premium/orders` bersamaan (mis. dua terminal `curl &`). Harapan: tepat satu baris `pending` untuk (siswa, paket) dan keduanya menerima pesanan yang sama (satu 201, satu 200, atau keduanya 200 bila yang pertama sudah commit).
2. **Aktivasi serentak** ditunda ke PAY-002 (butuh webhook).

## Cara menjalankan di lokal (Git Bash, folder repo)

Lihat balasan task; ringkas: buat `feat/pay-001` dari `feat/audit-001`, merge `feat/prem-001`, `git apply` patch, jalankan `php artisan migrate`, `php artisan test --filter=Payment`, lalu `php artisan test` penuh.

## Hasil lokal

Putaran 1 (`php artisan test` penuh, komputer lokal, PHP 8.3.30; dilaporkan Pemilik): 824 lulus, 2 gagal, total 826 test, 5.233 assertion.

| Test gagal                                                                                                         | Penyebab                                                                                                                                                        | Perbaikan                                                                                                                             |
| ------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| `Deploy\ImageFilesTest` (baris 248: vercel-deploy.md tidak menyebut PAYMENT_GATEWAY)                               | Test mensyaratkan setiap variabel di `.env.example` disebut di `docs/ops/vercel-deploy.md`; blok `PAYMENT_*` dari PAY-001 belum didokumentasikan.               | Lima baris variabel `PAYMENT_*` ditambahkan ke tabel env di `docs/ops/vercel-deploy.md`. Kode tidak berubah.                          |
| `Payment\FakeGatewayContractTest::webhook_nominal_bukan_bilangan_bulat...` (baris 199: `25000` seharusnya ditolak) | Kesalahan test, bukan kode: `json_encode(25000.0)` tanpa `JSON_PRESERVE_ZERO_FRACTION` menulis `25000`, jadi yang sampai ke `verifyWebhook` adalah integer sah. | Helper test memakai `JSON_PRESERVE_ZERO_FRACTION`. `FakeGateway` tidak berubah (float, termasuk `25000.0`, tetap ditolak sesuai C-4). |

Putaran 2 (setelah dua perbaikan di atas; komputer lokal, dilaporkan Pemilik, 10 Des 2026):

- `php artisan test --filter=ImageFilesTest`: 12 lulus (158 assertion).
- `php artisan test --filter=FakeGatewayContractTest`: 12 lulus (36 assertion).
- `php artisan test` penuh: **826 lulus, 0 gagal** (5.237 assertion), 354,28 detik.

Belum terbukti (tetap masuk FEAT-TEST-001): POST serentak pada (siswa, paket) yang sama, dan perilaku di Preview (cache database untuk status `FakeGateway`).
