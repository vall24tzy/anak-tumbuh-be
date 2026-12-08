# FEAT-QR-001 — Log

**Status:** kode, test, dan dokumen selesai ditulis; menunggu review silang Orang 2. **PIC:** Orang 1 · **Tanggal:** 3 Des 2026 · **Cabang:** `deploy/feat-qr-001`, dibuat dari `deploy/feat-school-001` (54e1637). Belum DONE sampai direview dan di-merge sesudah FEAT-SCHOOL-001.

## Dikerjakan

Endpoint kartu QR sekelas: guru menekan satu tombol, backend menerbitkan token QR untuk semua siswa aktif di rombelnya yang belum pernah punya QR, lalu mengirim data kartunya (nama siswa, kelas, sekolah dengan kecamatan dan kabupaten, dan `qr_payload`); frontend yang menggambar QR dan mencetak. Inti penerbitan token dipisah dari `QrTokenService::regenerate()` menjadi `issueToken()` agar dipakai bersama tanpa menyalin penandatanganan payload, dan kontrak `regenerate()` tidak berubah. Seluruh penerbitan satu transaksi, audit `qr_regenerate` ditulis setelah commit, dan ada limiter khusus 5 per menit per akun. Baris siswa roster juga dikunci (`FOR UPDATE`, urut id) sebelum kelayakan dibaca ulang; ini keputusan di luar spesifikasi (lihat bagian "Keputusan di luar spesifikasi").

Berkas: `QrTokenService` (ekstraksi `issueToken()`); baru `QrCardService`, `QrCardController`, `ThrottleQrCards`; `routes/v1/qr-token.php`; `AppServiceProvider` (limiter `qr-cards`); `bootstrap/app.php` (alias `throttle.qr-cards`); test baru `tests/Feature/Student/QrCardsTest.php` (21 test); `docs/addendum/FEAT-QR-001.md`.

## Diperiksa

Test baru: role dan scope (401, 403, 404 identik, 403 bukan rombel aktif, Teacher inactive pada semua rombel); kelayakan siswa (aktif, belum pernah punya QR, tanpa baris `qr_tokens`, inactive, graduated, rombel lain, yang sudah punya QR tidak berubah); atomik (kegagalan pada siswa ke-2 menggulung semuanya, nol audit); audit satu baris per siswa dan terbukti ditulis di luar transaksi; login QR end-to-end untuk semua payload, token lama tidak berlaku lagi; panggilan kedua kosong dan payload pertama tetap valid; `no-store`; `qr_payload` tidak ada di log; limiter (ke-6 429, 401 dan 403 tidak memakai kuota, akun lain tidak terpengaruh, permintaan yang lolos `jwt` dan `role` memakai kuota walau 404); parameter tak dikenal diabaikan; routing tidak bentrok.

## STATUS EKSEKUSI

Lokal Orang 1 (PHP 8.3, `.env` ada, `DB_HOST=127.0.0.1`), 4 Des 2026: suite penuh **739 passed (4698 assertions)**, 0 gagal, 513,60 dtk. Cocok dengan perkiraan 718 (basis `deploy/feat-school-001`) + 21 test baru.

Sebelumnya, di sandbox (bukan komputer Orang 1):

- Test baru: 21 passed (143 assertions). `QrTokenTest` yang sudah ada: 8 passed.
- Uji mutasi: test gagal pada 8 kesalahan yang sengaja dibuat (throttle sebelum `jwt`/`role`, audit di dalam transaksi, tanpa transaksi, mengabaikan `regenerated_at`, `Log::info` memuat payload, tanpa `no-store`, siswa inactive ikut, tidak memeriksa rombel aktif Teacher).
- Suite penuh: 731 passed, 8 gagal; basis (`feat-school-001`) 710 passed dengan 8 gagal yang sama (selisih tepat 21). Kedelapan itu ada di `Deploy\TrustedProxies*Test` dan `Security\EnforceHttpsTest`, gagal juga pada kode asli di sandbox, hijau di lokal Orang 1 pada baseline sebelumnya. Hasil lokal sudah ada di atas.
- Waktu respons di database lokal sandbox: 40 siswa 0,13 dtk, 200 siswa 0,63 dtk.

## Keputusan di luar spesifikasi: penguncian baris (`FOR UPDATE`)

**Status: keputusan teknis Orang 1, disahkan Pemilik (SoT-Amendment bagian 8).** Addendum QR/School bagian 1 dan DF-05 tidak menyebut penguncian; yang tertulis hanya satu transaksi dan atomik. Penguncian ditambahkan di `QrCardService::issueForRombel()` untuk menutup satu celah: dua permintaan hampir bersamaan pada rombel yang sama (mis. klik ganda lewat dua tab, atau dua guru) bisa sama-sama menerbitkan token untuk siswa yang sama dan saling membatalkan token yang baru dibuat.

Cara kerjanya, dan syarat yang dijaga (dari review Orang 2):

1. Id siswa roster diambil (aktif, assignment aktif di rombel itu).
2. Baris `students` untuk id itu dikunci dengan `FOR UPDATE`, **urut id**. Urutan tetap membuat dua permintaan tidak saling menunggu dalam lingkaran (tidak ada deadlock antar permintaan).
3. SESUDAH kunci didapat, siswa dan `qrToken`-nya dibaca ULANG (`with(['user','qrToken'])` dieksekusi setelah kunci). Kelayakan ("belum pernah punya QR") dihitung dari pembacaan ulang ini, bukan dari pembacaan sebelum kunci. Bila urutannya dibalik, kunci tidak mencegah apa pun. Permintaan kedua melihat `regenerated_at` sudah terisi dan melewati siswa itu.
4. Kunci dipegang sampai commit, jadi kartu hanya dikirim untuk token yang sudah commit.

Konsekuensi yang diterima:

- Selama transaksi (0,13 dtk untuk 40 siswa dan 0,63 dtk untuk 200 siswa di sandbox) baris siswa itu tidak bisa diubah proses lain (mis. `PATCH /students/{id}`, lifecycle). Waktu ke Supabase belum diukur (lihat bawah).
- `POST /qr-tokens/{student_id}/regenerate` (satuan) TIDAK mengambil kunci ini, jadi regenerate satuan yang tepat bersamaan dengan kartu sekelas pada siswa yang sama bisa saling menimpa (yang terakhir menang, token yang pertama tidak berlaku). Tidak ditutup di task ini.
- Belum ada test dengan dua koneksi paralel sungguhan; test saat ini hanya membuktikan logika dalam satu proses (lihat "Belum bisa dipastikan").
  Bila kelak penguncian dicabut: hapus baris `lockForUpdate()` di `QrCardService`; spesifikasi (satu transaksi, atomik) tetap terpenuhi.

## Belum bisa dipastikan

- Penguncian baris (dua permintaan hampir bersamaan) hanya diuji secara logika dalam satu proses; belum diuji dengan dua koneksi paralel sungguhan.
- Waktu respons ke Supabase (latensi jaringan per query) belum diukur; tiap siswa memakai sekitar dua query. Perlu diukur di Preview sebelum dipakai rombel besar.
- Test limiter memakai cache array; perilaku dengan cache production (Vercel, multi-instance) mengikuti konfigurasi cache di sana.

## Catatan basis dan urutan merge

Cabang dari `deploy/feat-school-001`; merge SESUDAH FEAT-SCHOOL-001. `deploy/vercel-pilot` masih di e98fc26 dan DEPLOY-SECURITY-002 belum di-merge, jadi test penjaga Concurrency tidak ada di basis ini. Bila review SCHOOL-001 menuntut perubahan, patch ini mungkin perlu rebase.

## Keterbatasan yang diterima (DF-04)

Tidak idempoten; panggilan kedua tidak mengembalikan kartu yang sudah dibuat. Pemulihan per siswa lewat `POST /qr-tokens/{student_id}/regenerate`.

## Review silang (Orang 2, 4 Des 2026): OK, tanpa temuan yang menahan kode

Laporan lengkap: `FEAT-QR-001-review-silang.md` (Orang 2). Dibaca dari diff cabang `deploy/feat-qr-001` commit 60db85a.

| #   | Pemeriksaan                                                                   | Hasil                                                                                                                                                                                                                                                                             |
| --- | ----------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Hanya berkas task ini yang berubah (`git diff --stat`)                        | **OK.** Sepuluh berkas: `QrCardController`, `ThrottleQrCards`, `AppServiceProvider` (limiter), `QrCardService`, `QrTokenService` (ekstraksi), `bootstrap/app.php` (alias), addendum, team log, `routes/v1/qr-token.php`, `QrCardsTest`. Diff dihitung terhadap `feat-school-001`. |
| 2   | `php artisan test` penuh hijau                                                | **OK.** Lokal Orang 1: 739 passed (4698 assertions), 0 gagal. Hasil Pemilik (folder deploy tanpa `.env`, variabel sesi diisi manual; label warning karena itu, bukan kegagalan test): 734 warnings, 5 passed (4698 assertions), 0 gagal (739 test).                                                                                        |
| 3   | Throttle memakai middleware khusus, urutan `jwt`, `role`, lalu throttle       | **OK.** Route `['jwt','role:teacher','throttle.qr-cards']`; kunci `user:{id}` dari guard `api`; mengikuti pola `ThrottlePasswordChange`.                                                                                                                                          |
| 4   | Audit ditulis setelah commit; `AuditLogService` dan `audit_logs` tidak diubah | **OK.** `record()` dipanggil di luar `DB::transaction`, satu baris per siswa yang diterbitkan.                                                                                                                                                                                    |
| 5   | Kontrak `regenerate()` tidak berubah (`QrTokenTest` hijau)                    | **OK.** `regenerate()` tetap memeriksa scope, memanggil `issueToken()`, lalu menulis audit. `QrTokenTest` ikut lulus di suite penuh lokal.                                                                                                                                        |
| 6   | Tidak ada `Log::` yang memuat payload atau respons                            | **OK.** Tidak ada `Log::` di service, controller, maupun middleware; ada test `qr_payload_tidak_masuk_log_aplikasi`.                                                                                                                                                              |

## Tindak lanjut review silang

- **Kunci `FOR UPDATE` (jawaban poin 1):** pola dinyatakan benar dan aman lewat pooler transaksi Supabase. Penguat 1 DIKERJAKAN: test `penguncian_baris_siswa_terbit_urut_id_dan_sebelum_qr_tokens_dibaca_ulang` menangkap SQL lewat `DB::listen` dan membuktikan `FOR UPDATE` pada `students` terbit sebelum `qr_tokens` dibaca ulang, dengan `ORDER BY "id" ASC` dan id menaik. Penguat 2 (uji manual dua permintaan hampir bersamaan di database uji lokal; harapan satu respons berisi seluruh kartu dan satu lagi `cards` kosong dengan `skipped_already_issued` sebesar jumlah siswa): **belum dijalankan oleh Orang 1** (butuh dua sesi psql). Urutan `FOR UPDATE` sudah dibuktikan test otomatis penguat 1; uji dua permintaan bersamaan diserahkan ke FEAT-TEST-001 di Preview.
- **Efek samping kunci (addendum bagian 4 diperbarui):** yang dikunci adalah baris `students`, jadi `UPDATE students SET poin` oleh siswa yang sedang mengisi kebiasaan menunggu sampai transaksi kartu selesai (audit sudah di luar transaksi, jadi singkat). `regenerate()` satuan tidak mengunci.
- **Pemetaan 404/403 (poin 2):** cocok; `QrCardService::resolveRombel()` identik dengan `HabitRecapService::resolveRombel()`.
- **Limiter dan cache (poin 3), untuk FEAT-TEST-001 di Preview:** Preview memakai `CACHE_STORE=database`, `phpunit.xml` memaksa `array`, jadi suite tidak membuktikan driver `database`. Buktikan di Preview: enam POST dalam semenit dari satu akun Teacher, yang keenam 429 dengan `Retry-After` dan `rate_limit_exceeded`, dan akun Teacher lain tidak terpengaruh.
- **Waktu respons (poin 4), untuk FEAT-TEST-001 di Preview:** belum terukur. Perkiraan kueri sekitar 3N tambah beberapa (125 untuk 40 siswa, 600 untuk 200 siswa). Ukur 40 dan 200 siswa dengan fungsi hangat. Ambang usulan: bila 200 siswa lebih dari sekitar 4 detik, optimalkan dengan satu upsert token dan satu INSERT banyak baris untuk audit.
- **F-2 (siswa dipindah rombel di antara dua kueri):** rentang milidetik, diterima; tidak diperbaiki.
- **F-4 (urutan `fullname` bergantung collation):** FE yang mengurutkan bila perlu urutan mutlak.

## STATUS EKSEKUSI SUSULAN

Satu test baru ditambahkan di susulan ini (`QrCardsTest`, kini 22 test). Dijalankan di lokal Orang 1 (terminal λ, PHP 8.3, `.env` ada, `DB_HOST=127.0.0.1`), 5 Des 2026:

- `php artisan test --filter=QrCardsTest`: **22 passed (150 assertions)**.
- `php artisan test` penuh: **740 passed (4705 assertions)**, 0 gagal, 463,00 dtk. Cocok dengan perkiraan 739 + 1 test baru.
