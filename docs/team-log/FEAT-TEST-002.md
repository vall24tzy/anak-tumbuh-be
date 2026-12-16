# FEAT-TEST-002 — Log (akun BE-3)

**Tanggal:** 16 Des 2026 · **Cabang:** `deploy/feat-test-002` · **Dasar:** `deploy/feat-integ-001` 510dba9 · **Sifat:** hanya berkas test baru dan dua berkas docs. Tidak ada perubahan di `app/`, `routes/`, `config/`, `database/`, atau test yang sudah ada.

## 1. Yang dikerjakan

Dua berkas test baru (12 test) yang menutup temuan T-6: paritas `qr_pending_count` dengan kartu sekelas, dan audit `student_create` non-blocking. Rincian kasus: `docs/addendum/FEAT-TEST-002.md`.

## 2. STATUS EKSEKUSI (jujur)

| Hal | Status |
|---|---|
| Hasil lokal Pemilik (PHP 8.3.30, Windows) | Dua berkas baru: **12 passed (123 assertions)**, 54,70 dtk (16 Des 2026). Suite penuh lokal: belum dijalankan untuk cabang ini |
| Sandbox (pembanding; PHP 8.3.6, PostgreSQL 16) | Kedua berkas: **12 passed (123 assertions)** pada 510dba9 + berkas test baru |
| Regresi folder terkait di sandbox | `tests/Feature/Premium`, `tests/Feature/Audit`, `SuperAdminQrTest`, `SuperAdminStudentCreateImportTest`, `QrCardsTest`, `StudentImportAllOrNothingTest`: **178 passed, 1 skipped (1996 assertions)**, termasuk 12 test baru |
| Suite penuh | **Tidak dijalankan** di sandbox |
| Uji mutasi | Dijalankan di sandbox (bagian 3); kode dikembalikan |
| Preview/Supabase, Windows | Tidak diuji |

## 3. Hasil uji mutasi (sementara, sandbox)

Tiap mutasi diterapkan ke kode aplikasi, test dijalankan, lalu berkas dikembalikan (`git status` pada `app/` bersih sesudahnya).

| # | Mutasi (sementara) | Berkas | Test yang menangkap |
|---|---|---|---|
| M1 | Hapus syarat tahun aktif pada `qr_pending_count` (`AND ay.id IS NOT NULL`) | `PremiumService.php` | 3 gagal: rombel tahun lama, tanpa tahun aktif, dua tahun |
| M2 | `qr_pending_count` tidak membatasi `students.status = active` | `PremiumService.php` | 2 gagal: campuran, Teacher |
| M3 | Join tahun ajaran `qr_pending_count` tanpa `is_active` | `PremiumService.php` | 3 gagal: tahun lama, tanpa tahun aktif, dua tahun |
| M4 | Kartu sekelas tanpa syarat tahun ajaran aktif | `QrCardService.php` | 3 gagal: tahun lama, tanpa tahun aktif, dua tahun |
| M5 | Kartu sekelas tidak membatasi siswa `active` (kedua pemeriksaan) | `QrCardService.php` | 2 gagal: campuran, Teacher. Percobaan pertama hanya menghapus satu dari dua pemeriksaan berlapis dan tidak berdampak, sehingga diulang dengan keduanya |
| M6 | `AuditLogService` melempar ulang exception | `AuditLogService.php` | 2 gagal: POST /students dan import commit (non-blocking) |
| M7 | Teacher ikut diaudit pada `POST /students` | `StudentService.php` | 1 gagal: Teacher tanpa audit |
| M8 | Teacher ikut diaudit pada import commit | `StudentImportService.php` | 1 gagal: Teacher tanpa audit |
| M9 | Audit import ditulis di dalam transaksi batch per baris (audit sesudah commit tetap ada, sehingga ganda) | `StudentImportService.php` | 4 gagal: non-blocking import, Teacher, setelah commit, import ditolak |
| M10 | `POST /students`: audit dipindah ke dalam transaksi pembuatan (audit sesudah commit dimatikan). Ditambahkan saat pemeriksaan pembanding 16 Des 2026 | `StudentService.php` | 4 gagal, termasuk `super admin post students audit ditulis setelah siswa tersimpan...`; tiga lainnya gagal karena import juga memakai `store()` |

Batas: mutasi dipilih penulis test; tidak ada alat mutation testing otomatis. Mutasi hanya membuktikan test menangkap regresi tertentu, bukan semua regresi.

## 4. Temuan

Tidak ada temuan baru pada kode aplikasi. Satu catatan proses: pemeriksaan status `active` pada kartu sekelas berlapis dua kali (`QrCardService.php`), sehingga menghapus salah satunya tidak mengubah perilaku; test hanya menangkap bila keduanya hilang.

## 5. Tabel review silang (diisi pemeriksa)

**Sifat:** pemeriksaan pembanding oleh Claude (akun BE-3), **akun yang sama dengan penulis test ini**. Bukan review independen. Dikerjakan 16 Des 2026 dengan membaca ulang commit `d735944` dan menjalankan satu mutasi tambahan (M10) di sandbox.

| Pemeriksa | Tanggal | Butir yang diperiksa | Hasil | Catatan |
|---|---|---|---|---|
| Claude (pembanding) | 16 Des 2026 | Cakupan perubahan: hanya berkas test dan docs baru, tanpa kode aplikasi dan tanpa mengubah test lama | Sesuai | `git diff 510dba9 d735944 --stat`: 4 berkas, 567 baris ditambah, 0 dihapus; tidak ada berkas di `app/`, `routes/`, `config/`, `database/` |
| Claude (pembanding) | 16 Des 2026 | Kriteria paritas pada test sama dengan aturan SoT (DS-06, keputusan 13 Des opsi C, addendum QR-Cards-School 1.2): siswa `active`, token belum terbit atau tanpa baris, assignment `active`, tahun ajaran `is_active` | Sesuai | `QrPendingParityTest.php`: enam skenario; bandingkan `qr_pending_count` dengan `meta.total` dan isi `cards`, bukan hanya jumlah |
| Claude (pembanding) | 16 Des 2026 | Test paritas menangkap regresi | Sesuai | M1 sampai M5 tertangkap (bagian 3). Percobaan pertama M5 tidak berdampak karena pemeriksaan `active` berlapis dua, sudah dicatat |
| Claude (pembanding) | 16 Des 2026 | Audit non-blocking dan Teacher tanpa audit | Sesuai | M6, M7, M8 tertangkap; test mencatat upaya penulisan, bukan hanya jumlah baris |
| Claude (pembanding) | 16 Des 2026 | Audit ditulis sesudah commit: import | Sesuai | M9 tertangkap |
| Claude (pembanding) | 16 Des 2026 | Audit ditulis sesudah commit: `POST /students` | Sesuai (setelah mutasi tambahan) | **Celah ditemukan pada pemeriksaan:** test ke-6 ada, tetapi tidak ada mutasi yang membuktikannya menangkap audit di dalam transaksi. M10 dijalankan dan tertangkap (4 gagal) |
| Claude (pembanding) | 16 Des 2026 | Listener test tidak bocor ke test lain | Sesuai (hasil Pemilik) | `tearDown` memanggil `AuditLog::flushEventListeners()`; suite penuh lokal Pemilik 1052 passed, 4 skipped, 0 gagal. Angka itu dari Pemilik, tidak saya jalankan ulang |
| Claude (pembanding) | 16 Des 2026 | Kasus yang tidak dicakup | Catatan | (1) `qr_pending_count` dihitung per halaman daftar rombel (agregat memakai id halaman); tidak ada test dengan lebih dari 20 rombel. (2) Dua penerbitan serentak pada rombel yang sama tidak diuji di sini (ditutup test lama `QrCardsTest`/`StudentImportRealTransactionTest` untuk sebagian). (3) Paritas pada Preview/Supabase dan di luar pembungkus `RefreshDatabase` tidak diuji; pembanding kedalaman transaksi memakai nilai dasar, bukan angka 0 |
| Claude (pembanding) | 16 Des 2026 | Independensi | Tidak independen | Penulis dan pemeriksa sama. Review oleh pihak lain tetap terbuka bila Pemilik menginginkannya |
