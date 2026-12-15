# FEAT-SCHOOL-002 — Log

**Status:** kode, test, dan dokumen selesai; test penuh sudah dijalankan di lokal Orang 1 (747 lulus); menunggu review silang Orang 2. **PIC:** Orang 1 · **Tanggal:** 8 Des 2026 · **Cabang:** `deploy/feat-school-002` (bertumpu pada `deploy/feat-school-001-audit`, commit 1bcabde). **Dependensi:** FEAT-SCHOOL-001.

## Dikerjakan
`school` pada `GET /auth/me` untuk Headmaster dan Teacher kini `{id, name, kecamatan, kabupaten}` (nilai `null` bila belum diisi, kunci tetap ada). Student dan Super Admin tidak berubah. Dasar: addendum Peninjau `API-Contract-v1.3-Addendum-FEAT-Auth-Me-School.md` (DRAF), keputusan Pemilik pilihan A1. Detail: `docs/addendum/FEAT-SCHOOL-002.md`.

Berkas: `app/Http/Resources/User/MeResource.php` (metode baru `staffSchoolData()`, `schoolData()` Student tidak disentuh); test baru `tests/Feature/Auth/MeStaffSchoolRegionTest.php` (7 test); `docs/addendum/FEAT-SCHOOL-002.md`; log ini. Tanpa migration, route, middleware, audit, atau dependensi composer.

## Diperiksa
Klaim addendum soal `schoolData()` yang dipakai bersama `staffProfile()` dan blok Student cocok dengan kode. `AuthMeTest` ada. Pemuatan relasi `school` lazy, jadi dua kunci baru tidak menambah query. Test: empat kunci berurutan, sekolah lama null, Student tetap `{id, name}`, Super Admin dan profil tanpa sekolah, nilai baru setelah `PATCH` dengan token sama, field sekolah lain tidak muncul, jumlah query.

## STATUS EKSEKUSI
**Hasil sah (lokal Orang 1, 8 Des 2026; folder deploy tanpa .env), dijalankan pada commit eb17e8a:** `php artisan test` penuh: **747 passed, 0 gagal (4732 assertions), 282,94 detik.** 747 = 740 (dasar SCHOOL-001-audit) + 7 test baru. Tidak ada asersi test lama yang diubah.

Pembanding dari sandbox (bukan hasil sah; PHP 8.3.6, PostgreSQL 16):
- Test baru: 7 passed. `tests/Feature/Auth` bersama `SchoolUpdateTest`: 141 passed.
- Suite penuh sandbox: 739 passed, 8 gagal (`Deploy\TrustedProxies*Test`, `Security\EnforceHttpsTest`; gagal juga pada kode asli di sandbox karena lingkungan; di lokal 0 gagal).
- Uji mutasi (sandbox): pada kode lama 4 dari 7 test baru gagal; bila `schoolData()` diubah untuk semua role, test Student gagal.
- Jumlah query `GET /auth/me` Headmaster: 4 sebelum, 4 sesudah; `schools` dibaca satu kali.
- Merge percobaan (sandbox, cabang percobaan terpisah): dengan `feat/prem-001` (b4ac975) `MeResource.php` dan `MeStudentRombelPhotoTest.php` auto-merge tanpa konflik; dengan `feat/prem-002` (d3d8d50) tanpa konflik tambahan. Suite penuh pada gabungan (konflik `SchoolResource` diselesaikan manual): 806 passed, 1 skipped, 11 gagal = 8 lingkungan + 3 dari interaksi SCHOOL-001 x PREM-001 yang bukan dari task ini (rincian di addendum bagian 5). **Merge percobaan belum diulang di lokal.**

## Hal yang perlu diketahui
- **Dasar dokumen belum lengkap** (addendum bagian 4): task belum ada di Task Board v1.9, Matrix v5.4 DRAF_2 belum punya baris View via `/auth/me`, penegasan A1 belum di SoT-Amendment, addendum Peninjau masih DRAF. Dikerjakan atas persetujuan Pemilik.
  - **Pembaruan 10 Des 2026:** keempat gap sudah ditutup di dokumen (Board v2.0, Matrix #83, SoT bagian 10 di `feat/doc-003` 9148d4c, addendum DRAF v2 di cabang ini, 75143e7). Semuanya masih DRAF dan belum tertanda; detail di addendum bagian 4.
- **Temuan baru di luar task ini (untuk Orang 2):** `PremiumEndpointsTest::premium_until_bukan_fillable_dan_tidak_masuk_allowlist` gagal pada gabungan SCHOOL-001 + PREM-001 karena komentar di `UpdateSchoolRequest.php` baris 15 memuat kata `premium_until`. Patch MERGE-FIX yang ada hanya menangani dua test SCHOOL-001. Tidak saya ubah di cabang ini (di luar cakupan).
- **Koreksi redaksi DRAF addendum Peninjau bagian 3 (untuk Orang 2):** DRAF menulis "relasi `school` sudah dimuat untuk `GET /auth/me`". Di kode tidak ada eager load: `AuthController::me()` memanggil `AuthService::me()` yang hanya membungkus `MeResource`, sehingga `headmaster`/`teacher` lalu `school` dimuat malas. Kesimpulan tidak berubah (tidak ada query baru, karena model `School` diambil utuh), tetapi redaksinya perlu diperbaiki.
- Cabang null untuk staf tanpa profil hanya bisa diuji langsung pada resource (lewat HTTP ditolak 403 oleh gerbang `jwt`).
- Butir opsional dari Peninjau (uji mutasi F-4 SCHOOL-001-audit; draf kasus uji FEAT-TEST-001) belum dikerjakan.

## Review silang (Orang 2)
Dikosongkan untuk Orang 2.

| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Hanya berkas task ini yang berubah (`git diff --stat` terhadap `deploy/feat-school-001-audit`) | |
| 2 | `php artisan test` penuh hijau | |
| 3 | `schoolData()` Student tidak berubah; metode staf terpisah | |
| 4 | Tepat empat kunci, tanpa `premium_until` | |
| 5 | Jumlah query tidak bertambah | |
