# FEAT-ADMIN-003 — Log

**Status:** kode, test, dan dokumen selesai ditulis; BELUM DONE (menunggu hasil test lokal). **PIC:** Orang 1 (juga Pemilik) · **Tanggal:** 11 Des 2026 · **Cabang:** `deploy/feat-admin-003` dari `feat/prem-001` (b4ac975). **Dependensi:** FEAT-PREM-001 (review saya sampai d6e8296; dua commit sesudahnya hanya dokumen), SoT-Amendment-FEAT-ADMIN-DS01-DS08. Ikut merge setelah PREM-001.

## Dikerjakan
Tiga field baru pada item `GET /schools/{school_id}/rombels` (Super Admin, hanya baca). Detail dan definisi: `docs/addendum/FEAT-ADMIN-003.md`. Berkas: `PremiumService`, `RombelPremiumResource`, `SchoolRombelCountsTest` (baru, 6), satu asersi di `PremiumEndpointsTest`.

## STATUS EKSEKUSI
**Dijalankan di sandbox (bukan komputer pemilik)**; PHP 8.3.6, PostgreSQL 16. Hasil sah = hasil lokal, **belum dijalankan**.
- `SchoolRombelCountsTest` + `PremiumEndpointsTest`: 32 passed (272 assertions). Tanpa perubahan `app/`: 4 dari 6 test baru gagal (dua lainnya tidak bergantung pada field baru).
- Suite penuh: 752 passed, 8 gagal (4774 assertions); delapan = `Deploy\TrustedProxies*Test` dan `Security\EnforceHttpsTest` (lingkungan sandbox).
- Kesamaan dengan `qr-cards` (merge percobaan sementara dengan `origin/deploy/feat-qr-001`, test sementara tidak di-commit): `qr_pending_count` = 3, `qr-cards` menerbitkan 3 kartu, dilewati 1 (sudah punya QR); siswa inactive dan graduated tidak ikut. Konflik merge hanya di `SchoolResource.php` (SCHOOL-001 lawan PREM-001, sudah dikenal).
- BELUM terbukti: waktu respons dengan banyak rombel dan siswa di Supabase.

## Tabel review (pemeriksaan pembanding oleh Claude; bukan review independen)
| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Lima field lama dan urutannya tidak berubah; tiga field baru di akhir | |
| 2 | `student_count` dan `qr_pending_count` sesuai keputusan pemilik; `qr_pending_count` ≤ `student_count` | |
| 3 | `qr_pending_count` sama dengan jumlah kartu `qr-cards` | |
| 4 | Jumlah query tetap (tidak per baris) | |
| 5 | Hanya baca, tanpa audit; Headmaster, Teacher, Student tetap 403; Matrix #16 tidak berubah | |
| 6 | Satu asersi lama yang diubah hanya menambah tiga kunci | |
| 7 | Test lokal hijau | |

## Catatan pemeriksaan pembanding (13 Des 2026)

**Sifat:** pemeriksaan pembanding oleh Claude, bukan review independen. Dilakukan dengan **membaca kode dan dokumen di clone sandbox** pada `ba8ce74`; DS dibaca pada `docs/feat-admin` `061b7ed`. **Tidak ada test yang dijalankan** pada pemeriksaan ini. Task ini tetap BELUM DONE (hasil test lokal belum ada). Catatan ini tidak mengubah status dan tidak mengubah tabel review di atas.

| # | Pemeriksaan | Hasil | Bukti (berkas:baris) |
|---|---|---|---|
| 1 | Hanya Super Admin; role lain 403 | Sesuai | `routes/v1/premium.php`:10 (`jwt`, `role:super_admin`) dan :15; test `SchoolRombelCountsTest.php`:192. |
| 2 | Lima field lama dan urutannya tetap, tiga field baru di akhir | Sesuai | `RombelPremiumResource.php`:17-25; test :72; satu asersi lama di `PremiumEndpointsTest` hanya menambah tiga kunci. |
| 3 | `wali_kelas` dan `student_count` | Sesuai | `PremiumService.php`:259 (`tca.is_active`, urut nama lalu id), :250 (`sca.status = active`), :266; test :86 dan :110. |
| 4 | `qr_pending_count` | Sesuai untuk definisi yang ditulis; **belum dinyatakan sepenuhnya sesuai** (lihat temuan 1) | `PremiumService.php`:248 (`LEFT JOIN qr_tokens`) dan :252 (`s.status = active` dan `regenerated_at IS NULL`). Syarat siswa sama dengan `QrCardService.php`:52-55, :64, :75. |
| 5 | Jumlah query tidak per baris | Sesuai (dibaca, tidak dijalankan) | Dua query agregat per halaman (`PremiumService.php`:248-252 dan :257-263) di luar paginasi; test :130. |
| 6 | Hanya baca, tanpa audit | Sesuai (dibaca) | Test :192. |

**Temuan (dicatat; keputusan tetap pada pemilik):**
1. **Filter tahun ajaran aktif tidak diterapkan pada kedua perhitungan.** Addendum Contract kartu QR sekelas bagian 1.2 butir 2 mensyaratkan assignment aktif pada tahun ajaran yang `is_active` di sekolahnya. Baik `qr_pending_count` (`PremiumService.php`:248-252) maupun penerbitan kartu (`QrCardService.php`:52-55) tidak memeriksa `academic_years.is_active`. Untuk rombel tahun aktif (bawaan) dan untuk Teacher hasilnya sama; untuk rombel tahun lama (`?academic_year_id=` tahun lama) keduanya tetap menghitung dan menerbitkan. Keduanya konsisten satu sama lain, tetapi menyimpang dari butir 2 itu. Kesesuaian task ini belum dinyatakan penuh sebelum hal ini diputuskan (lihat temuan nomor 2 di catatan 13 Des pada log FEAT-ADMIN-001).
2. **Tidak ada bukti permanen test paritas** `qr_pending_count` dengan jumlah kartu `qr-cards`. Daftar test di `SchoolRombelCountsTest.php` tidak memuatnya; satu-satunya bukti adalah merge percobaan sementara (tercatat di bagian STATUS EKSEKUSI di atas), tidak di-commit.
3. **DS-06 menyebut "tiga field lama"**, sedangkan implementasi mempertahankan **lima** field lama (`id`, `name`, `grade_level`, `academic_year_id`, `premium_until`). Sudah dicatat di addendum bagian 4 butir 1; teks DS tidak diubah.
4. **Hasil test lokal belum ada** untuk task ini; angka di log hanya dari sandbox.

**Belum terbukti oleh pemeriksaan ini:** semua test; waktu respons dengan banyak rombel dan siswa di Supabase.

## Perubahan 13 Des 2026 (keputusan Pemilik opsi C; belum di-commit)

Riwayat di atas tidak diubah. Detail: addendum `FEAT-ADMIN-003.md`, "Pembaruan 13 Des 2026". Menggantikan temuan nomor 1 pada catatan pemeriksaan pembanding 13 Des di atas (filter tahun ajaran aktif).

- **Perubahan:** `qr_pending_count` hanya menghitung assignment pada Academic Year yang `is_active` di sekolahnya; rombel tahun ajaran lama = 0. `student_count` dan field lain tidak berubah.
- **Test:** `SchoolRombelCountsTest` 7 test (satu asersi diubah, satu test baru).

**STATUS EKSEKUSI (perubahan ini):**
- **Lokal (PHP 8.3.30), dijalankan pemilik 13 Des 2026 pada commit `410da9b`:** `SchoolRombelCountsTest` 7 passed (39 assertions); suite penuh `php artisan test` **761 passed (4795 assertions), 0 gagal**. Angka 761 = 753 yang lulus di sandbox + 8 test lingkungan (`Deploy\TrustedProxies*Test`, `Security\EnforceHttpsTest`) yang lulus di lokal. Perkiraan sebelumnya (753) keliru karena memakai baseline 752 milik ADMIN-001; baseline cabang ini 760. Hasil ini dilaporkan pemilik; tidak dijalankan ulang oleh pemeriksa.
- **Sandbox (hanya pembanding; PHP 8.3.6, PostgreSQL 16; sandbox terbukti menjalankan test):**
  - `SchoolRombelCountsTest`: 7 passed (39 assertions) untuk perubahan 13 Des; folder `Audit` 8 passed.
  - Suite penuh per folder: 761 test, 753 passed dan 8 gagal, kedelapannya kelompok lingkungan (`Deploy\TrustedProxies*Test`, `Security\EnforceHttpsTest`) seperti pada kode asli.
  - Uji mutasi: perubahan kode dicabut, dua test gagal (2 failed, 5 passed); dikembalikan, semua lulus.
- **Belum terbukti:** hasil lokal; paritas lintas endpoint dengan `qr-cards` (cabang ini tidak memuat `QrCardService`; setelah merge atau FEAT-TEST-001, K2).
- Task tidak dinyatakan DONE oleh catatan ini.
