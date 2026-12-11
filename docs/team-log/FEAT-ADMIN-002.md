# FEAT-ADMIN-002 — Log

**Status:** kode, test, dan dokumen selesai ditulis; BELUM DONE (menunggu hasil test lokal). **PIC:** Orang 1 (juga Pemilik) · **Tanggal:** 10 Des 2026 · **Cabang:** `deploy/feat-admin-002` dari `deploy/vercel-pilot` (e98fc26). **Dependensi:** SoT-Amendment-FEAT-ADMIN-DS01-DS08 (ditandatangani 10 Des 2026), bukti E7 dan E8 (selesai, `FEAT-ADMIN-002-bukti-E7-E8`).

## Dikerjakan
Super Admin create/import Student, status import terbuka untuk Super Admin (pemilik batch), audit `student_create` hanya untuk Super Admin, dan import all-or-nothing untuk Teacher dan Super Admin. Detail dan daftar perbedaan terhadap SoT: `docs/addendum/FEAT-ADMIN-002.md`.

## STATUS EKSEKUSI
**Dijalankan di sandbox (bukan komputer pemilik)**; PHP 8.3.6, PostgreSQL 16. Hasil sah = hasil lokal, **belum dijalankan**.
- `SuperAdminStudentCreateImportTest`: 13 passed (107 assertions). Tanpa perubahan `app/` dan `routes/`: 13 dari 13 gagal.
- Suite penuh: 700 passed, 8 gagal (4417 assertions); delapan gagal = `Deploy\TrustedProxies*Test` dan `Security\EnforceHttpsTest` (lingkungan sandbox, gagal juga pada kode asli).
- BELUM terbukti: rollback pada koneksi PostgreSQL sungguhan di luar `RefreshDatabase` (test berjalan dalam transaksi test sehingga rollback diuji sebagai savepoint); waktu respons import 200 baris (semua baris valid tetap diproses saat ada kesalahan, ~0,6 dtk per baris); dua commit bersamaan; kegagalan di tengah commit (exception tak terduga) tidak diuji langsung.

## Keputusan teknis kecil (saya ambil)
Commit ditolak tetap HTTP 200 + `committed:false` (kontrak dan test lama tidak berubah); 422 `validation_failed` untuk rombel di Academic Year non-aktif; status batch `rejected`; all-or-nothing hanya di `StudentImportService` agar import guru tidak berubah.

## Tabel review (pemeriksaan pembanding oleh Claude; bukan review independen)
| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Teacher tidak berubah (scope, pesan galat, tanpa audit) | |
| 2 | Headmaster dan Student 403 pada create dan keempat endpoint import | |
| 3 | Super Admin tetap 403 pada PATCH, reset-password, inactive, graduate | |
| 4 | Scope Super Admin dari Rombel; AY non-aktif 422; cross_school_nisn dan F-53 berlaku | |
| 5 | All-or-nothing: satu kesalahan = nol tersimpan (Student, User, assignment, audit) | |
| 6 | Semua kesalahan dilaporkan (row, field, code, message) dan terbaca lewat status | |
| 7 | Import guru (Headmaster) tidak berubah | |
| 8 | Dua test lama yang diubah hanya sebatas keputusan ini | |
| 9 | Test lokal hijau | |
