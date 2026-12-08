# FEAT-SCHOOL-002 — Log

**Status:** kode, test, dan dokumen selesai ditulis; menunggu dijalankan di lokal Orang 1 dan review silang Orang 2. **PIC:** Orang 1 · **Tanggal:** 8 Des 2026 · **Cabang:** `deploy/feat-school-002` (bertumpu pada `deploy/feat-school-001-audit`, commit 1bcabde). **Dependensi:** FEAT-SCHOOL-001.

## Dikerjakan
`school` pada `GET /auth/me` untuk Headmaster dan Teacher kini `{id, name, kecamatan, kabupaten}` (nilai `null` bila belum diisi, kunci tetap ada). Student dan Super Admin tidak berubah. Dasar: addendum Peninjau `API-Contract-v1.3-Addendum-FEAT-Auth-Me-School.md` (DRAF), keputusan Pemilik pilihan A1. Detail: `docs/addendum/FEAT-SCHOOL-002.md`.

Berkas: `app/Http/Resources/User/MeResource.php` (metode baru `staffSchoolData()`, `schoolData()` Student tidak disentuh); test baru `tests/Feature/Auth/MeStaffSchoolRegionTest.php` (7 test); `docs/addendum/FEAT-SCHOOL-002.md`; log ini. Tanpa migration, route, middleware, audit, atau dependensi composer.

## Diperiksa
Klaim addendum soal `schoolData()` yang dipakai bersama `staffProfile()` dan blok Student cocok dengan kode. `AuthMeTest` ada. Pemuatan relasi `school` lazy, jadi dua kunci baru tidak menambah query. Test: empat kunci berurutan, sekolah lama null, Student tetap `{id, name}`, Super Admin dan profil tanpa sekolah, nilai baru setelah `PATCH` dengan token sama, field sekolah lain tidak muncul, jumlah query.

## STATUS EKSEKUSI
**Belum dijalankan di lokal Orang 1.** Semua angka di bawah dari sandbox (PHP 8.3.6, PostgreSQL 16, `vendor/` dari `composer.lock`), bukan komputer Orang 1:
- Test baru: 7 passed (59 assertions). `tests/Feature/Auth` bersama `SchoolUpdateTest`: 141 passed (914 assertions).
- Suite penuh cabang ini: 739 passed, 8 gagal (4717 assertions). Kedelapan gagal sama dengan catatan sebelumnya (`Deploy\TrustedProxies*Test`, `Security\EnforceHttpsTest`; gagal juga pada kode asli di sandbox, kemungkinan karena `.env` sandbox). 739 + 8 = 747 = 740 (dasar SCHOOL-001-audit) + 7 test baru.
- Uji mutasi: pada kode lama 4 dari 7 test baru gagal; bila `schoolData()` diubah untuk semua role, test Student gagal.
- Jumlah query `GET /auth/me` Headmaster: 4 sebelum, 4 sesudah; `schools` dibaca satu kali.
- Merge percobaan (cabang percobaan terpisah, cabang asli tidak diubah): dengan `feat/prem-001` (b4ac975) `MeResource.php` dan `MeStudentRombelPhotoTest.php` auto-merge tanpa konflik; dengan `feat/prem-002` (d3d8d50) tanpa konflik tambahan. Suite penuh pada gabungan ketiganya (konflik `SchoolResource` diselesaikan manual): 806 passed, 1 skipped, 11 gagal = 8 lingkungan + 3 test dari interaksi SCHOOL-001 × PREM-001 yang **bukan** dari task ini (gagal juga tanpa commit SCHOOL-002). Rincian ketiganya di addendum bagian 5.
Hasil sah: `php artisan test` di lokal Orang 1 (belum dijalankan).

## Hal yang perlu diketahui
- **Dasar dokumen belum lengkap** (addendum bagian 4): task belum ada di Task Board v1.9, Matrix v5.4 DRAF_2 belum punya baris View via `/auth/me`, penegasan A1 belum di SoT-Amendment, addendum Peninjau masih DRAF. Dikerjakan atas persetujuan Pemilik.
- **Temuan baru di luar task ini (untuk Orang 2):** `PremiumEndpointsTest::premium_until_bukan_fillable_dan_tidak_masuk_allowlist` gagal pada gabungan SCHOOL-001 + PREM-001 karena komentar di `UpdateSchoolRequest.php` baris 15 memuat kata `premium_until`. Patch MERGE-FIX yang ada hanya menangani dua test SCHOOL-001. Tidak saya ubah di cabang ini (di luar cakupan).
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
