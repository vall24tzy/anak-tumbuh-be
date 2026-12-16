# FEAT-TEST-002 — Test PHPUnit permanen lintas fitur (temuan T-6)

Status: **DRAF**, 16 Des 2026. Cabang `deploy/feat-test-002`, dasar `deploy/feat-integ-001` 510dba9 (gabungan semua fitur). Sifat: **hanya berkas test dan dokumen**; tidak ada perubahan kode aplikasi, route, konfigurasi, migrasi, dan tidak ada asersi test lain yang diubah. Tanpa dependensi composer baru.

Asal: FEAT-REVIEW-001 bagian ADMIN-001 dan ADMIN-002b, temuan **T-6** (paritas `qr_pending_count` dengan kartu sekelas hanya terbukti dari pembacaan kode; non-blocking audit `student_create` tanpa test khusus). Dasar aturan: SoT-Amendment FEAT-ADMIN DS-06 (`qr_pending_count`), keputusan 13 Des 2026 opsi C (tahun ajaran aktif), addendum FEAT-QR-Cards-School bagian 1.2, IMP-AON-01 (audit `student_create` non-blocking, hanya Super Admin, setelah commit batch). Tidak ada rule bisnis baru.

## 1. Berkas

| Berkas | Isi | Test |
|---|---|---|
| `tests/Feature/Premium/QrPendingParityTest.php` | Paritas `qr_pending_count` (`GET /schools/{school_id}/rombels`, Super Admin) dengan kartu yang diterbitkan `POST /rombels/{id}/qr-cards` | 6 |
| `tests/Feature/Student/StudentCreateAuditNonBlockingTest.php` | Audit `student_create`: non-blocking, tanpa audit Teacher, urutan setelah commit | 6 |

## 2. Kasus

**Paritas** (selalu: jumlah `cards` = `meta.total` = `qr_pending_count` yang dibaca sebelum penerbitan; sesudah penerbitan `qr_pending_count` = 0):
1. Rombel tahun aktif campuran: 2 siswa token belum terbit, 1 tanpa baris `qr_tokens`, 1 sudah terbit (masuk `skipped_already_issued`), 1 `inactive`, 1 `graduated`, 1 assignment `ended`. `student_count` 6, pending 3; token `inactive`/`graduated`/`ended` tidak berubah.
2. Rombel tahun ajaran lama (`?academic_year_id=`): `student_count` tetap dihitung, pending 0, `cards: []`, token tidak berubah, tanpa audit `qr_regenerate`.
3. Sekolah tanpa tahun ajaran aktif: daftar bawaan kosong; dengan tahun eksplisit pending 0 dan `cards: []`.
4. Siswa dengan assignment aktif di dua tahun ajaran: dihitung sekali, hanya di rombel tahun aktif; rombel lama 0; muncul satu kali di kartu.
5. Teacher menerbitkan jumlah yang sama dengan pending rombelnya.
6. Penerbitan di satu sekolah tidak mengubah pending sekolah lain.

**Audit `student_create`** (kegagalan audit disimulasikan dari test dengan listener model `AuditLog::creating` yang melempar; pencatatan upaya memakai listener yang sama tanpa melempar):
1. Super Admin `POST /students`, audit gagal: 201, siswa, assignment aktif, dan `qr_tokens` tetap ada; satu peringatan log `audit_logs write failed (non-blocking)`.
2. Super Admin import commit, audit gagal: 200 `committed: true`, 3 siswa, batch `done`; tiga peringatan log.
3. Teacher (`POST /students` dan import): nol upaya menulis audit, nol baris.
4. Import Super Admin: tiap audit ditulis pada kedalaman transaksi yang sama dengan sebelum import (di luar transaksi batch) dan saat itu seluruh batch sudah tersimpan.
5. Import Super Admin ditolak: nol siswa, nol upaya audit.
6. `POST /students` Super Admin: audit ditulis setelah siswa tersimpan; aktor dan target benar.

## 3. Catatan teknis

- Kedalaman transaksi dibandingkan dengan nilai dasar `DB::transactionLevel()` pada awal test (pembungkus `RefreshDatabase`), jadi berlaku di lingkungan uji maupun produksi. Test transaksi nyata di luar pembungkus tetap ada di `StudentImportRealTransactionTest` (tidak diubah).
- `tearDown` memanggil `AuditLog::flushEventListeners()` supaya listener test tidak bocor ke test lain.
- Tiap test memakai paling banyak dua panggilan `qr-cards` per akun (batas 5/menit per akun tidak terganggu).

## 4. Uji mutasi (sementara; kode dikembalikan setelah tiap mutasi)

Lihat tabel hasil di `docs/team-log/FEAT-TEST-002.md` bagian 3. Kesembilan mutasi tertangkap oleh minimal satu test; `app/` bersih sesudahnya.

## 5. Yang tidak dicakup

- Kasus gagal-di-tengah-transaksi dan dua permintaan serentak: sudah ditutup `StudentImportRealTransactionTest` (tidak diubah).
- Paritas pada Supabase/Preview dan Windows: belum diuji.
- Test ini tidak mengubah keputusan T-2/T-3/T-4 (ADMIN-001) dan tidak menambah perilaku baru.
