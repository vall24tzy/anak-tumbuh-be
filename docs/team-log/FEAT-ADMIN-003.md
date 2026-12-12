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
