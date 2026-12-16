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

Batas: mutasi dipilih penulis test; tidak ada alat mutation testing otomatis. Mutasi hanya membuktikan test menangkap regresi tertentu, bukan semua regresi.

## 4. Temuan

Tidak ada temuan baru pada kode aplikasi. Satu catatan proses: pemeriksaan status `active` pada kartu sekelas berlapis dua kali (`QrCardService.php`), sehingga menghapus salah satunya tidak mengubah perilaku; test hanya menangkap bila keduanya hilang.

## 5. Tabel review silang (diisi pemeriksa)

| Pemeriksa | Tanggal | Butir yang diperiksa | Hasil | Catatan |
|---|---|---|---|---|
|  |  |  |  |  |
