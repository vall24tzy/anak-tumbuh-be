# FEAT-ADMIN-001 — Log

**Status:** SELESAI (hasil lokal 10 Des 2026); kode, test, dan dokumen selesai ditulis dan terverifikasi di lokal. **PIC:** Orang 1 (juga Pemilik) · **Tanggal:** 10 Des 2026 · **Cabang:** `deploy/feat-admin-001` dari `deploy/feat-qr-001` (df5a452). **Dependensi:** SoT-Amendment-FEAT-ADMIN-DS01-DS08 (ditandatangani 10 Des 2026, di cabang `docs/feat-admin`) dan FEAT-QR-001 (DONE). Catatan: Task Board v2.0 baris 20 masih menulis "dokumen DS belum ditandatangani"; saya ikuti dokumen yang bertanda.

## Dikerjakan

Super Admin (global) pada `qr-cards` dan `regenerate`, dan `qr_regenerated_at` di list. Detail dan keputusan pemilik di `docs/addendum/FEAT-ADMIN-001.md`. Berkas kode: `routes/v1/qr-token.php`, `QrCardService`, `QrTokenService`, `StudentListResource`, `StudentService` (satu baris), dua komentar controller/resource. Test: `SuperAdminQrTest` (baru, 12), dua test lama disesuaikan.

## STATUS EKSEKUSI

**Hasil lokal pemilik (PHP 8.3.30)** menjadi acuan sah; hasil sandbox sebelumnya (PHP 8.3.6, PostgreSQL 16) dicatat sebagai pembanding.

- `SuperAdminQrTest` (lokal): **12 passed (88 assertions)**, durasi `41.80s`.
- Suite penuh `php artisan test` (lokal): **752 passed, 0 gagal (4788 assertions)**, durasi `260.54s`.
- Pembanding sandbox sebelumnya: gabungan test QR terkait 51 passed (302 assertions); suite penuh 744 passed, 8 gagal (4773 assertions) pada `Deploy\TrustedProxies*Test` dan `Security\EnforceHttpsTest` (lingkungan sandbox)—kini terbukti hijau di lokal.
- Uji mutasi (sandbox): tanpa perubahan kode (route dan app dicabut), 8 dari 12 test baru gagal; 4 sisanya test negatif/tak berubah (Headmaster dan Student 403, Teacher tidak berubah, hanya dua route).
- BELUM terbukti: waktu respons rombel besar di Supabase, limiter dengan cache `database` di Preview (FEAT-TEST-001); bukti E4 (limiter global dan TRUSTED_PROXIES) tetap menunggu.

## Gap yang dicatat

1. Dua asersi lama diubah (hak Super Admin dibalik DS-03 dan DS-07).
2. DS 2.1 dan AC board menulis "rombel lain 404 identik" untuk Teacher; kode dan QR-001 menetapkan 403 untuk rombel lain di sekolah yang sama. Teks DS dan board perlu diluruskan; tidak diubah di sini.
3. Aturan regenerate satuan Super Admin hanya siswa `active` tidak ada di DS (keputusan pemilik).
4. Matrix #84 sudah memuat baris regenerate satuan; nomor dan isi tidak saya ubah.

## Tabel review (pemeriksaan pembanding oleh Claude; bukan review independen)

| #   | Pemeriksaan                                                                       | Hasil                       |
| --- | --------------------------------------------------------------------------------- | --------------------------- |
| 1   | Cakupan hanya QR; tanpa endpoint, migration, atau dependensi baru                 |                             |
| 2   | Teacher tidak berubah (403 rombel lain sekolah sama, 404 sekolah lain/tidak ada)  |                             |
| 3   | Headmaster dan Student 403 pada kedua endpoint                                    |                             |
| 4   | Respons, throttle, no-store, kunci FOR UPDATE, audit setelah commit tidak berubah |                             |
| 5   | Aktor audit Super Admin                                                           |                             |
| 6   | `qr_regenerated_at` hanya di list untuk Super Admin, tanpa N+1                    |                             |
| 7   | Dua asersi lama yang diubah hanya sebatas mengeluarkan Super Admin                |                             |
| 8   | Test lokal hijau                                                                  | Lulus (752 passed, 0 gagal) |

## Catatan pemeriksaan pembanding (13 Des 2026)

**Sifat:** pemeriksaan pembanding oleh Claude, bukan review independen. Dilakukan dengan **membaca kode dan dokumen di clone sandbox** pada `3b34392`; DS dibaca pada `docs/feat-admin` `061b7ed` (sudah memuat koreksi redaksi 404/403). **Tidak ada test yang dijalankan** pada pemeriksaan ini. Angka test di log ini tetap hasil lokal pemilik di atas. Catatan ini tidak mengubah status task dan tidak mengubah tabel review di atas.

| # | Kelompok pemeriksaan | Hasil | Bukti (berkas:baris) |
|---|---|---|---|
| 1 | Super Admin boleh `qr-cards` (global, rombel tidak ada 404) dan regenerate; Headmaster dan Student 403 | Sesuai | `routes/v1/qr-token.php`:12 dan :19 (`role:teacher,super_admin`); `QrCardService.php`:128-133 (`Rombel::find`, 404); test `SuperAdminQrTest.php`:74 dan :144. Test 401 (tanpa token) tidak saya baca; 401 dijamin middleware `jwt` pada kedua route. |
| 2 | Teacher tidak berubah: sekolah lain atau tidak ada 404, rombel lain di sekolah sama 403, Teacher inactive 403 | Sesuai (kode); test Teacher inactive tidak diperiksa | Cabang Teacher di `QrCardService.php` dari baris 138 tidak ada dalam diff terhadap `df5a452`. Teks DS 2.1 sudah dikoreksi di `061b7ed` (DS baris 32 dan 33). Test `SuperAdminQrTest.php`:160. |
| 3 | Regenerate: Super Admin hanya siswa `active` (inactive atau graduated 403), siswa tidak ada 404, audit `qr_regenerate` beraktor Super Admin | Sesuai (kode); aturan belum tercermin di DS-03 dan Matrix #84 | `QrTokenService.php`:44 (404), :50-55 (403 bila bukan `active`), :68 (audit atas pemanggil); `QrCardService.php`:93; test :99, :192, :217. |
| 4 | `qr_regenerated_at` di list hanya untuk Teacher dan Super Admin, tanpa N+1 | Sesuai | `StudentListResource.php`:23; `StudentService.php`:72 (`with qrToken` untuk Super Admin); test :236 dan :257 (jumlah query sama untuk 2 dan 6 siswa). |
| 5 | Throttle `qr-cards` per akun; asersi test lama | Sesuai | `routes/v1/qr-token.php`:19 (urutan `jwt`, `role`, `throttle.qr-cards`); test :176. Diff dua test lama hanya mengeluarkan Super Admin dari daftar larangan; asersi Headmaster dan Student tidak berubah. |

**Temuan (dicatat; tidak ada yang saya nilai menahan; keputusan tetap pada pemilik):**
1. **H2 pada draf kasus uji FEAT-TEST-001 perlu klarifikasi.** H2 menulis rombel tahun ajaran lama menghasilkan 200 dengan `cards: []`. Kode dan test (`QrCardService.php`:125-127; `SuperAdminQrTest.php`:122) menghasilkan `meta.total` 1, sesuai addendum bagian 3 butir 3 (Super Admin tanpa batas tahun ajaran aktif). Yang benar perlu dipilih; belum ada yang diubah.
2. **Penyimpangan dari addendum Contract kartu QR sekelas bagian 1.2 butir 2** (assignment aktif pada tahun ajaran yang `is_active`): untuk Super Admin kode tidak menegakkannya. Ini keputusan pemilik 10 Des (addendum bagian 3 butir 3) dan perlu dicatat sebagai pengecualian saat v1.4.
3. **Aturan "regenerate Super Admin hanya siswa `active`"** ada di addendum dan di gap nomor 3 di atas, tetapi belum di DS-03 dan belum di teks Matrix #84 (yang hanya menulis "siswa tidak ada = 404").
4. **Limiter regenerate:** `POST /qr-tokens/{id}/regenerate` tidak punya limiter, sama seperti sebelum task ini (Teacher maupun Super Admin). Limiter global regenerate dan `TRUSTED_PROXIES` (E4, DS bagian 5a) tetap terbuka dan tidak diubah task ini.

**Belum terbukti oleh pemeriksaan ini:** test 401 tanpa token dan test Teacher inactive 403 (berasal dari FEAT-QR-001; tidak saya baca, jadi tidak ada bukti dari pemeriksaan ini); waktu respons rombel besar di Supabase dan limiter dengan cache `database` di Preview (FEAT-TEST-001).

## Perubahan 13 Des 2026 (dua keputusan Pemilik; belum di-commit)

Riwayat di atas tidak diubah. Detail: addendum `FEAT-ADMIN-001.md`, "Pembaruan 13 Des 2026".

1. **Regenerate Super Admin hanya siswa `active`:** hanya penegasan dokumen (DS bagian 7, Matrix #84, BR 29 dan 36, Final Checklist, Changelog). Kode dan test tidak berubah.
2. **Opsi C (tahun ajaran aktif):** `QrCardService::issueForRombel()` hanya memproses assignment `active` pada Academic Year yang `is_active`; rombel tahun lama = 200 `cards: []`. Menggantikan gap nomor 3 dan catatan 13 Des nomor 1 dan 2 di atas (H2 kini sesuai).

**STATUS EKSEKUSI (perubahan ini):**
- **Lokal (PHP 8.3.30), dijalankan pemilik 13 Des 2026 pada commit `e565b6b`:** `SuperAdminQrTest` 14 passed (103 assertions); suite penuh `php artisan test` **754 passed (4803 assertions), 0 gagal**. Sesuai perkiraan (752 + 2 test baru). Hasil ini dilaporkan pemilik; tidak dijalankan ulang oleh pemeriksa.
- **Sandbox (hanya pembanding; PHP 8.3.6, PostgreSQL 16; sandbox terbukti menjalankan test pada commit dasar `8feb01e`: 12 passed pada `SuperAdminQrTest` sebelum perubahan):**
  - `SuperAdminQrTest`: 14 passed (103 assertions).
  - Suite penuh dibagi per folder (satu kali jalan lengkap): 754 test, 746 passed dan 8 gagal; delapan itu kelompok lingkungan `Deploy\TrustedProxies*Test` dan `Security\EnforceHttpsTest`, kelompok yang sama yang gagal di sandbox pada kode asli.
  - Uji mutasi: perubahan kode dicabut, tiga test baru gagal (3 failed, 11 passed); dikembalikan, 14 passed.
- **Belum terbukti:** hasil lokal; waktu respons rombel besar di Supabase; limiter di Preview (tetap FEAT-TEST-001).
- Tabel review silang tidak diisi (pemeriksa belum ada). Task tidak dinyatakan DONE oleh catatan ini.
