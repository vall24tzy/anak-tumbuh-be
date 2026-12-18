# Team log FEAT-PAY-004 tahap 1: adapter Midtrans

Tanggal: 16 Des 2026 · Pelaksana: akun BE-5 (pengembang backend tunggal, juga Pemilik) · Pemeriksa pembanding: Claude (bukan review independen)
Cabang kerja: `deploy/feat-pay-004`, dari `deploy/feat-integ-001` (`510dba9`). Catatan implementasi: `docs/addendum/FEAT-PAY-004.md`. Sumber penyedia: lampiran `MIDTRANS-referensi-ringkas-16Des2026.md`.

## STATUS EKSEKUSI

**Hasil lokal Pemilik (16 Des 2026; worktree baru `deploy/feat-pay-004` dari `origin/deploy/feat-integ-001` @ `510dba9`, PostgreSQL lokal; patch FEAT-PAY-004 + FEAT-PAY-004-docs-ops, sebelum patch pembaruan aturan `fraud_status`):**
- `php artisan test --filter=MidtransGateway`: 53 passed (161 assertions), 16,71 dtk.
- `php artisan test --filter=ImageFilesTest`: 12 passed (163 assertions), 2,08 dtk.
- Suite penuh `php artisan test`: 4 dilewati, 1093 lulus (7490 assertions), 368,30 dtk, 0 gagal.

**Setelah patch pembaruan (aturan `fraud_status` kartu: `capture` tanpa `fraud_status` = `pending`, ditambah 1 kasus matriks dan 1 kasus `inquire`), hasil lokal Pemilik (16 Des 2026, worktree yang sama, 4 berkas final diverifikasi sha256):**
- `php artisan test --filter=MidtransGateway`: 54 passed (163 assertions).
- `php artisan test --filter=ImageFilesTest`: 12 passed (163 assertions).
- Suite penuh `php artisan test`: 4 dilewati, 1094 lulus (7492 assertions), 0 gagal.

Di sandbox (pembanding, PHP 8.3.6, PostgreSQL 16): `MidtransGateway` 54 passed (163 assertions); mutasi (aturan dikembalikan ke "fraud kosong = sah" untuk `capture`) membuat 2 test gagal.

Hasil lokal di atas diambil sebelum commit (hash commit tidak dicatat di dokumen ini). AC (2) dan (3) Board **BELUM terbukti** (butuh Midtrans sandbox sungguhan; dikerjakan Pemilik di BE uji setelah merge via INTEG-002, lalu FEAT-PAY-003).

**Uji mutasi sementara pada adapter (sandbox; tidak ada di patch):** tanda tangan memakai Server Key (31 gagal), tanpa penanganan 404 (2), nominal pecahan dibulatkan (1), expiry tanpa batas (1), `capture` challenge dianggap paid (1), tanda tangan tidak diperiksa (5), `capture` tanpa fraud dianggap paid (2). Semua tertangkap.

**BELUM terbukti / belum dijalankan:** seluruh perilaku Midtrans sungguhan (lihat "Belum terbukti").

## Tabel detail penyedia

| # | Detail | Nilai di adapter | Sumber |
|---|---|---|---|
| 1 | URL buat transaksi | sandbox `https://app.sandbox.midtrans.com/snap/v1/transactions`; production `https://app.midtrans.com/snap/v1/transactions` | dari lampiran (bagian 1) |
| 2 | Autentikasi | `Authorization: Basic base64(SERVER_KEY:)`, titik dua wajib; `Accept`/`Content-Type` JSON | dari lampiran (bagian 1) |
| 3 | Body minimum | `transaction_details.order_id`, `transaction_details.gross_amount` (integer) | dari lampiran (bagian 1) |
| 4 | Batas `order_id` | maks 50 karakter; huruf, angka, `- _ ~ .`; unik, sekali pakai | dari lampiran (bagian 1) |
| 5 | Kedaluwarsa | `expiry {unit: minute, duration}`; minimum 5 menit, maksimum 7 hari; Snap tidak mengirim webhook saat halaman kedaluwarsa | dari lampiran (bagian 1) |
| 6 | `expiry.start_time` | tidak dikirim | format dan sifat opsional TIDAK ada di lampiran: **dari ingatan (bawaan = sekarang), PERLU DIVERIFIKASI** (jawaban 7: belum tahu pasti; cadangan bila ditolak: kirim `start_time` = waktu pembuatan, format `YYYY-MM-DD HH:MM:SS +0700`) |
| 7 | URL kembali | `callbacks.finish` = `PAYMENT_RETURN_URL` | dari lampiran (bagian 1) |
| 8 | Respons buat transaksi | `redirect_url` menjadi `payment_url`; `token` tidak disimpan | dari lampiran (bagian 1) |
| 9 | Kode HTTP sukses buat transaksi | semua 2xx diterima | lampiran tidak menyebut kodenya (201 atau 200): tidak diasumsikan (jawaban 10: menerima semua 2xx sudah benar) |
| 10 | Respons `order_id` ganda / validasi gagal | 4xx (selain 401/403/408/429) = penolakan permanen; ID ganda diperlakukan sama | kode dan bentuk respons TIDAK ada di lampiran: **dari ingatan (400 dengan pesan order_id sudah dipakai), PERLU DIVERIFIKASI** (jawaban 9: desain aman = pesanan baru dengan `order_id` baru) |
| 11 | Deskripsi / item / customer | `description` tidak dikirim | nama field tidak ada di lampiran (hanya `item_details.price` disebut) |
| 12 | Metode pembayaran | `enabled_payments` tidak dikirim (semua metode yang aktif di dashboard tampil) | dari lampiran (bagian 1); daftar pengenal jenis pembayaran tidak ada di lampiran (bagian 7) |
| 13 | Field notifikasi | `order_id`, `status_code`, `gross_amount` (string, mis. `"10000.00"`), `transaction_status`, `transaction_id`, `fraud_status`, `signature_key` | dari lampiran (bagian 2) |
| 14 | Rumus tanda tangan | `SHA512(order_id + status_code + gross_amount + KUNCI)` heksadesimal, string mentah apa adanya | dari lampiran (bagian 2) |
| 15 | Kunci tanda tangan | Signature Secret Key, terpisah dari Server Key sejak 28 Okt 2026 | dari lampiran (bagian 2 dan 3) |
| 16 | Rotasi kunci | terima kunci lama atau baru selama rotasi | dari lampiran (bagian 2, halaman Access Keys) |
| 17 | Tempat `signature_key` | di body notifikasi (header diabaikan) | dari lampiran (bagian 2, daftar field notifikasi) |
| 18 | Kondisi sukses | `status_code` 200, `fraud_status` `accept` (untuk kartu), `settlement` atau `capture` | dari lampiran (bagian 2) |
| 19 | Arti status | `pending`, `capture`, `settlement`, `deny`, `cancel`, `expire`, `failure`; juga `authorize`, `refund`, `partial_refund` | dari lampiran (bagian 5) |
| 20 | Pemetaan ke empat status netral | settlement/capture(accept)=paid; pending=pending; expire=expired; cancel/deny/failure=failed; sisanya pending | pemetaan dari lampiran (bagian 5, "rekomendasi"); `status_code` ≠ 200 = pending dan aturan `fraud_status` (baris 29) adalah **keputusan teknis konservatif** |
| 21 | URL cek status | sandbox `https://api.sandbox.midtrans.com/v2/{order_id}/status`; production `https://api.midtrans.com/v2/{order_id}/status`; host BERBEDA dari Snap | dari lampiran (bagian 4) |
| 22 | Transaksi belum punya status | 404 atau "Payment not found" = pending, bukan galat | dari lampiran (bagian 4); apakah itu HTTP 404 atau `status_code` di body: lampiran tidak membedakan, **keduanya ditangani, PERLU DIVERIFIKASI di sandbox** (jawaban 11) |
| 23 | Bentuk respons status | sama dengan notifikasi | dari lampiran (bagian 2, "cara kedua memverifikasi") |
| 24 | Pengiriman ulang dan urutan | notifikasi bisa ganda dan tidak berurutan; 2xx = sukses; batas 30 detik, saran di bawah 5 detik | dari lampiran (bagian 2); penanganan idempoten ada di layanan PAY-002 (tidak diubah) |
| 25 | ID event | `mt-` + SHA256(`order_id|transaction_id|transaction_status|status_code|fraud_status`) | Midtrans tidak punya id event (tidak ada di lampiran): **keputusan teknis kecil** |
| 26 | Zona waktu `transaction_time` | tidak dipakai (`occurredAt` null) | zona waktu TIDAK ada di lampiran; jawaban 13 mengikat: jangan dipakai mengisi `occurred_at` sebelum diverifikasi |
| 27 | Izin Server Key | minimal Snap Checkout Write; izin baca status | dari lampiran (bagian 3); apakah Snap Checkout atau Core API yang menutup `GET status`: **PERLU DIVERIFIKASI di dashboard** (jawaban 12: mulai Snap Checkout Write; bila GET status 403, tambah Core API Read) |
| 28 | Nominal minimum penyedia | `payment.min_amount_idr` tidak diubah (1) | TIDAK ada di lampiran: **gap**, jangan ditebak (jawaban 5: nilai nanti tidak boleh lebih besar dari harga paket terkecil; verifikasi dengan transaksi sandbox terkecil; tabel per metode: halaman docs.midtrans.com "minimum and maximum transaction value", isinya belum terambil) |
| 29 | `fraud_status` kartu | `capture` WAJIB `fraud_status` `accept`, tanpanya `pending`; `settlement` tanpa `fraud_status` tetap sah | keputusan Pemilik 16 Des 2026 (jawaban 15); lampiran bagian 2 hanya menyebut `fraud_status` "untuk kartu"; kehadirannya pada non-kartu tidak terbukti. Aturan hanya memakai `capture` karena nilai `payment_type` kartu tidak ada di lampiran |

## Belum terbukti (menunggu Midtrans sandbox, Pemilik)

1. Transaksi sandbox bisa dibayar lewat QRIS, virtual account, dan e-wallet (AC 2).
2. Webhook sandbox sungguhan lolos pemeriksaan tanda tangan dan mengaktifkan premium (AC 3). Ini juga satu-satunya bukti bahwa Signature Secret Key dan rumus pada baris 14 benar.
3. Baris 6, 10, 22, 27 di atas, dan apakah `expiry` tanpa `start_time` diterima.
4. Perilaku `order_id` ganda saat jawaban pertama hilang (lihat addendum bagian 5).
5. Pada transaksi `expiry`: apakah Midtrans mengirim notifikasi `expire` (jawaban 8: belum terbukti; status `expired` tetap ditetapkan BE). Simpan satu payload contoh sandbox per metode (QRIS, VA BCA, GoPay), tanpa kunci, sebagai bukti kehadiran field (jawaban 15: wajib hanya `order_id`, `status_code`, `gross_amount`, `transaction_status`, `signature_key`).
6. Waktu respons webhook `paid` (memanggil `inquire` di dalam request) terhadap saran Midtrans di bawah 5 detik; batas panggilan keluar 3 detik.

## Jawaban Pemilik (16 Des 2026, atas prompt pertanyaan)

| # | Jawaban |
|---|---|
| 1 | Ya: patch `docs/ops/vercel-deploy.md` masuk sebagai **commit terpisah** dari kode adapter. Perluasan BOLEH DISENTUH hanya untuk berkas itu |
| 2 | Akun sandbox, Server Key, Signature Secret Key: **[ISI Pemilik]**, dilengkapi sebelum FEAT-PAY-003 (status saja, jangan nilai kunci) |
| 3 | Alamat BE uji untuk Notification URL: **[ISI Pemilik]**, bentuk `https://<alamat>/api/v1/webhooks/payment`; diatur di dashboard sandbox, tidak di repo |
| 4 | Metode uji awal: QRIS, satu VA (BCA), GoPay (simulator tersedia untuk QRIS dan GoPay). Metode dan harga final tetap OPEN-03 |
| 5 | `PAYMENT_MIN_AMOUNT_IDR` belum diketahui; tetap 1 sampai diverifikasi (baris 28) |
| 6 | Commit dan push `deploy/feat-pay-004` boleh sekarang. Merge ke `deploy/feat-integ-001` TIDAK sekarang: sekali dalam INTEG-002 setelah TEST-001A, TEST-001B, dan REVIEW-002 selesai, lalu BE uji di-deploy ulang. Uji sandbox (FEAT-PAY-003) SESUDAH merge itu |
| 7 | Belum tahu pasti (baris 6) |
| 8 | Belum tahu pasti; jangan mengandalkan notifikasi `expire`, status `expired` ditetapkan BE |
| 9 | Belum tahu; desain aman: bila jawaban pembuatan hilang, buat pesanan baru dengan `order_id` baru (baris 10) |
| 10 | Belum tahu (ingatan 201); menerima semua 2xx sudah benar |
| 11 | Belum tahu pasti; adapter menangani HTTP 404 dan `status_code` 404 di body sebagai `pending`; verifikasi dengan satu panggilan sandbox |
| 12 | Belum tahu pasti; mulai Snap Checkout Write, tambah Core API Read bila GET status 403 |
| 13 | Belum tahu (ingatan WIB, PERLU DIVERIFIKASI); `occurred_at` tetap null |
| 14 | Aman menurut dokumentasi (batas HTTP 30 dtk, saran < 5 dtk, cek status 3 dtk). Cek status gagal atau timeout = jangan aktifkan premium (kontrak PAY-002) dan jawab dengan kode yang memicu retry Midtrans. Tidak dipindah sekarang; ukur latensi di sandbox |
| 15 | Belum tahu pasti; `fraud_status` wajib hanya untuk kartu (baris 29). Simpan satu payload contoh per metode |
| 16 | Belum tahu; urusan FEAT-LEGAL-001, bukan sekarang |

Catatan atas jawaban 14: perilaku saat cek status gagal sudah sesuai (layanan PAY-002 mengembalikan 503 tanpa efek, Midtrans mengirim ulang; diuji `settlement_tetapi_inquire_masih_pending_503...` dan `webhook_pending_diabaikan_dan_inquire_gagal...`). Tidak ada perubahan kode.

## Langkah Pemilik di BE uji (sandbox; sesudah merge INTEG-002 dan deploy ulang)

1. Di dashboard Midtrans **sandbox**: buat Server Key dengan izin Snap Checkout Write dan baca status (tambah Core API Read bila GET status 403); salin Signature Secret Key (bukan Server Key). Server Key hanya tampil sekali.
2. Env di scope BE uji (nilai hanya lewat env/secret, jangan di repo): `PAYMENT_GATEWAY=midtrans`, `MIDTRANS_ENVIRONMENT=sandbox`, `MIDTRANS_SERVER_KEY`, `MIDTRANS_SIGNATURE_KEY`, dan `PAYMENT_RETURN_URL` (sudah ada). `PAYMENT_FAKE_ENABLED` jangan `true` di scope ini. Deploy ulang.
3. Dashboard Midtrans, Settings, **Payment Notification URL**: `https://<alamat BE uji>/api/v1/webhooks/payment` (https).
4. Metode aktif: QRIS, satu VA (BCA), dan GoPay (Snap Preference / dashboard). Uji dengan simulator sandbox (halaman Testing Payment on Sandbox).
5. Uji: buat pesanan dari akun siswa uji, buka `payment_url`, bayar lewat simulator, pastikan pesanan `paid` dan premium aktif; ulangi per metode. Catat waktu respons webhook dan satu payload contoh per metode.
6. Production: kunci production berbeda dan terpisah; aktivasi akun dan dokumen = FEAT-LEGAL-001.

## Berkas di luar daftar BOLEH DISENTUH

`docs/ops/vercel-deploy.md`: `ImageFilesTest` mewajibkan setiap variabel `.env.example` disebut di dokumen itu. **Disetujui Pemilik 16 Des 2026** (jawaban 1) sebagai commit terpisah (`FEAT-PAY-004-docs-ops.patch`). Hasil lokal: `ImageFilesTest` 12 passed (163 assertions) dengan kedua patch.

## Keputusan yang menunggu Anda

- Melengkapi [ISI] nomor 2 dan 3 sebelum FEAT-PAY-003.
- Nominal minimum Midtrans (`PAYMENT_MIN_AMOUNT_IDR`) setelah diverifikasi.
- Metode dan harga final (OPEN-03) dan syarat Production (FEAT-LEGAL-001).

## Tabel review silang (pemeriksaan pembanding oleh Claude, 18 Des 2026)

**Catatan jujur:** pemeriksa adalah Claude yang juga menulis adapter ini, jadi ini pandangan kedua oleh penulis yang sama, BUKAN review independen dan BUKAN validasi lokal. Dasar: `deploy/feat-integ-001` @ `78b1519` (memuat `df659a9` dan `b829474`). Dikerjakan dengan membaca kode dan menjalankan test di sandbox (pembanding, PHP 8.3.6, PostgreSQL 16): `MidtransGateway`, `FakeGatewayContractTest`, `PaymentWebhookTest` = 94 passed (384 assertions). Nomor baris mengacu ke `78b1519`.

| # | Pemeriksaan | Hasil | Bukti |
|---|---|---|---|
| 1 | Tidak ada kunci, token, atau payload sensitif di repo, log, pesan galat, `.env.example` | **Sesuai** | `git diff 510dba9..feat-pay-004` (tanpa `tests/`) tidak memuat nilai kunci; `.env.example:147-150` hanya nama variabel (kosong). Log adapter hanya memuat `order_id` dan kode HTTP (`MidtransGateway.php:94,106,195,208,293`); log layanan webhook hanya kode gateway dan id pesanan (`PaymentWebhookService.php:74,78,179,191`). Nilai kunci pada test adalah string uji (`SB-Mid-server-UJI`, `SIG-UJI`), dan test kebocoran `galat_dan_log_tidak_membocorkan...` ada |
| 2 | Tanda tangan dari string mentah; Signature Secret Key terpisah dari Server Key; rotasi lama+baru | **Sesuai** (rumus belum terbukti terhadap Midtrans, lihat P-1) | `MidtransGateway.php:120` (kunci dari `signature_key` dan `signature_key_previous`, bukan `server_key`), `:153` (`hash_equals`, semua kunci dicoba), `gross_amount` bukan string ditolak. Test: `webhook_ditandatangani_server_key_ditolak...`, `webhook_rotasi_kunci...`, `webhook_gross_amount_dihitung_dari_string_mentah...` |
| 3 | Pemetaan status sesuai lampiran bagian 5; ragu = `pending` | **Sesuai** | `:249-270` (settlement dan capture; `capture` wajib `fraud_status` accept `:262`; `deny`/`cancel`/`failure` = failed; `expire` = expired; sisanya pending). Test `statusMatrix` 17 kasus dan mutasi (2 gagal) |
| 4 | 404 / "Payment not found" pada cek status = `pending`; host Snap dan host API berbeda | **Sesuai** (bentuk respons sandbox belum terbukti) | `:203` (HTTP 404) dan `:222` (`status_code` 404 atau pesan "payment not found" di body); host `SNAP_HOSTS` dan `API_HOSTS` terpisah. Test `inquire_belum_ada_transaksi_404...` (5 varian) dan `inquire_settlement_paid...` |
| 5 | `expiry` selaras `expires_at` (5 menit sampai 7 hari); `expired` tidak menunggu webhook | **Sesuai** (penerimaan `expiry` tanpa `start_time` belum terbukti, lihat P-5) | `:303-308` (menit tersisa, dibulatkan ke atas, dijepit 5 sampai 10080). Status `expired` ditetapkan BE lewat UPDATE bersyarat `PremiumOrderService.php:317` dan ditampilkan `expired` oleh `PremiumOrderResource.php:12` walau belum ditandai. Test `expiry_diselaraskan...` |
| 6 | Klasifikasi `GatewayRejected` / `GatewayUnavailable` | **Sesuai** | `:296` (401, 403, 408, 429, 5xx, di luar 4xx = sementara) dan `:300` (4xx lain = permanen); `order_id` terlarang ditolak tanpa jaringan `:71`. Test `create_transaction_klasifikasi...`, `order_id_terlarang...`, dan alur `penolakan_permanen_penyedia_422...`, `galat_penyedia_saat_buat_pesanan_502...` |
| 7 | Tidak ada perubahan pada logika pesanan, webhook, premium, QR, import, migrasi, composer | **Sesuai** | `git diff --stat 510dba9 78b1519` pada `FakeGateway.php`, `PaymentWebhookService.php`, `PremiumOrderService.php`, `PremiumActivationService.php`, `database`, `composer.json`, `composer.lock` = kosong. PAY-004 menyentuh 9 berkas: `.env.example`, adapter, `PaymentGatewayManager`, `config/payment.php`, 2 test, addendum, team log, dan `docs/ops/vercel-deploy.md` (perluasan disetujui Pemilik 16 Des) |
| 8 | `FakeGateway` dan aturan T-2b tidak berubah | **Sesuai** | `FakeGateway.php` tidak ada di diff 510dba9..78b1519; `manager_fake_tetap...` dan `FakeGatewayContractTest` lulus |
| 9 | Test lokal hijau | **Sesuai** (laporan Pemilik, bukan hasil pemeriksa) | Lokal Pemilik pada `78b1519`: 1106 lulus, 4 dilewati, 0 gagal (7615 assertions); 54 test Midtrans lulus sebelum merge |

## Temuan (tidak diperbaiki, sesuai batas tugas)

Tidak ada temuan pemblokir.

| ID | Keparahan | Temuan | Saran (keputusan Anda) |
|---|---|---|---|
| P-1 | Informasi, penting | Test tanda tangan menghitung `SHA512(order_id + status_code + gross_amount + kunci)` dengan rumus yang sama dengan adapter (rumus itu dari lampiran bagian 2). Test lulus membuktikan adapter konsisten dengan lampiran, BUKAN bahwa Midtrans memakai rumus itu atau bahwa Signature Secret Key yang disalin benar | Satu-satunya bukti adalah webhook sandbox sungguhan (AC 3 FEAT-PAY-003). Jangan menganggap PAY-004 terbukti sebelum itu |
| P-2 | Rendah | `inquire()` yang menjawab paid dengan `gross_amount` hilang atau pecahan mengembalikan `amountIdr` null; layanan webhook menjawab 503 setiap kiriman ulang (premium tidak pernah aktif, tidak ada uang salah masuk). Tidak terjadi untuk pesanan bernominal bulat | Cukup dipantau di uji sandbox; bila terlihat, jadikan penolakan permanen (perubahan kode, butuh persetujuan) |
| P-3 | Rendah | Idempotensi `createTransaction` per `gatewayOrderId` bergantung pada penyedia (respons untuk `order_id` ganda belum diketahui): bila jawaban pertama hilang, pemanggilan ulang bisa menjadikan pesanan `failed` (`gateway_rejected`) dan siswa harus membuat pesanan baru. Sudah dicatat di addendum bagian 5 | Verifikasi di sandbox (jawaban 9) |
| P-4 | Informasi | Tanda tangan tidak valid dijawab 401, dan Midtrans mengirim ulang sampai 5 kali (lampiran bagian 2). Bila `MIDTRANS_SIGNATURE_KEY` salah diisi di BE uji, semua notifikasi sah ditolak sampai kunci diperbaiki | Cek pertama bila webhook sandbox gagal: log `payment webhook: invalid signature` (tanpa isi) |
| P-5 | Sedang bagi uji sandbox | `expiry` dikirim tanpa `start_time`; apakah diterima belum terbukti (jawaban 7). Bila Midtrans menjawab 400, setiap pesanan menjadi `failed` (`gateway_rejected`, 422) | Terlihat pada transaksi sandbox pertama, bukan diam-diam. Cadangan dari jawaban 7: kirim `start_time` = waktu pembuatan, format `YYYY-MM-DD HH:MM:SS +0700` (perubahan kode kecil, butuh persetujuan) |
| P-6 | Informasi | Throttle webhook per IP (120/menit) benar hanya bila `TRUSTED_PROXIES` benar di Vercel (sama dengan T-5 REVIEW-002) | Periksa saat uji sandbox |

## Belum diperiksa

Perilaku Midtrans sungguhan (semua butir "PERLU DIVERIFIKASI" di atas), latensi webhook `paid`, dan nilai variabel Vercel. Hasil lokal Pemilik untuk pemeriksaan ini tidak berlaku (tidak ada kode atau test yang diubah).
