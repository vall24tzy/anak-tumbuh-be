# FEAT-INTEG-001 — Log

**Status:** penyelesaian konflik, perbaikan test, T-1, skrip akun uji, dan dokumen selesai ditulis; **belum DONE** (belum ada merge lokal, hasil lokal, migrasi, atau deploy). **PIC:** pengembang backend tunggal (akun BE-1) · **Tanggal:** 15 Des 2026.

Urutan merge, konflik, dan perubahan: `docs/addendum/FEAT-INTEG-001.md`.

## STATUS EKSEKUSI
**Hasil lokal (PHP 8.3.30): BELUM ADA.**

Pembanding sandbox saja (PHP 8.3.6, PostgreSQL 16):
- Gabungan sebelum perbaikan: 1028 lulus, 4 dilewati, 12 gagal (8 lingkungan `Deploy\TrustedProxies*` dan `Security\EnforceHttpsTest`, 3 lintas fitur, 1 bom waktu).
- Sesudah perbaikan: 1032 lulus, 4 dilewati, 8 gagal lingkungan.
- T-1: tanpa aturan baru test gagal dengan 500; dengan aturan 422.
- Migrasi upgrade dari skema `e98fc26` dan `PremiumPlanSeeder`: berhasil.
- Skrip akun uji dijalankan dua kali (tidak menduplikasi); login staf dan siswa berhasil; `is_premium` sesuai tabel akun.

**Belum terbukti:** migrasi pada Supabase uji; build dan deploy Preview; smoke test di Preview; login dari FE (CORS, Vercel Authentication); waktu respons import 100 baris dan `qr-cards` (TEST-001).

## Hasil di BE uji (diisi sesudah dijalankan)
| Langkah | Hasil |
| --- | --- |
| Suite penuh lokal | |
| Migrasi 6 berkas dan seeder paket | |
| URL BE uji | |
| Smoke test | |
| Akun uji dibuat | |

## Tabel review (pemeriksaan pembanding; bukan review independen)

| # | Pemeriksaan | Hasil |
| --- | --- | --- |
| 1 | Konflik diselesaikan tanpa kehilangan kode kedua sisi | |
| 2 | Tidak ada perubahan logika aplikasi selain konflik dan T-1 | |
| 3 | Suite penuh lokal 0 gagal | |
| 4 | Tidak ada password atau rahasia di repo | |
| 5 | `PAYMENT_FAKE_ENABLED` tidak ada di Production | |
