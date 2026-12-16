# FEAT-INTEG-001 — Log

**Status:** sisi BE selesai dijalankan di BE uji (15 Des 2026): merge, test lokal, migrasi, deploy Preview, CORS empat aplikasi FE, akun uji, dan smoke test (`4/4`). Tersisa di sisi FE: konfirmasi alias dan login dari FE ke BE uji. Waktu respons dan hal lain di luar task ini ada di FEAT-TEST-001. **PIC:** pengembang backend tunggal (akun BE-1) · **Tanggal:** 15 Des 2026.

Urutan merge, konflik, dan perubahan: `docs/addendum/FEAT-INTEG-001.md`.

## STATUS EKSEKUSI

**Hasil lokal (PHP 8.3.30): SELESAI — 1040 lulus, 4 dilewati, 0 gagal (7318 assertions, 429.06s).**

Pembanding sandbox saja (PHP 8.3.6, PostgreSQL 16):

- Gabungan sebelum perbaikan: 1028 lulus, 4 dilewati, 12 gagal (8 lingkungan `Deploy\TrustedProxies*` dan `Security\EnforceHttpsTest`, 3 lintas fitur, 1 bom waktu).
- Sesudah perbaikan: 1032 lulus, 4 dilewati, 8 gagal lingkungan.
- T-1: tanpa aturan baru test gagal dengan 500; dengan aturan 422.
- Migrasi upgrade dari skema `e98fc26` dan `PremiumPlanSeeder`: berhasil.
- Skrip akun uji dijalankan dua kali (tidak menduplikasi); login staf dan siswa berhasil; `is_premium` sesuai tabel akun.

**Terbukti di tahap ini:** migrasi pada Supabase uji (total 30, pending 0); `PremiumPlanSeeder` (2 paket Premium); skrip akun uji ke host pooler Supabase (10 akun); deploy Preview manual via CLI (`https://anaktumbuh-ju7mwj5gk-nisrina1.vercel.app`); smoke test di Preview (`PASS=4 FAIL=0`).
**Belum terbukti:** login dari FE (CORS, Vercel Authentication, serta kepastian alias/variabel khusus di FE); waktu respons import 100 baris dan `qr-cards` (TEST-001).

## Hasil di BE uji (diisi sesudah dijalankan)

| Langkah                           | Hasil                                                                                                                                                                 |
| --------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Suite penuh lokal                 | 1040 passed, 4 skipped, 0 failed (7318 assertions, 429.06s)                                                                                                           |
| Migrasi 6 berkas dan seeder paket | Migrasi berhasil (total 30, pending 0 via pooler 5432); `PremiumPlanSeeder` berhasil (2 paket Premium)                                                                |
| URL BE uji | `https://anaktumbuh-qc2jjmab5-nisrina1.vercel.app` (deploy ulang setelah CORS; sebelumnya `https://anaktumbuh-ju7mwj5gk-nisrina1.vercel.app`; CLI `npx vercel deploy` tanpa `--prod`, GitHub belum terhubung) |
| Smoke test | `PASS=4 FAIL=0` pada URL terbaru (`uji_superadmin`: `GET /up = 200`, login staf 200 + token, `GET /auth/me = 200` `super_admin`, `GET /schools = 200` `meta.total=8`) |
| Akun uji dibuat | Diperbarui via pooler Supabase: 14 akun (1 Super Admin, 2 Headmaster, 4 Teacher, 7 siswa; termasuk rombel Uji Kartu QR dengan 3 siswa belum punya QR); sekolah A `Pangalengan` / `Kabupaten Bandung Barat`, sekolah B keduanya `null` |

## Tabel review (pemeriksaan pembanding; bukan review independen)

| #   | Pemeriksaan                                                | Hasil                                                                                                                                                                                                                                                                    |
| --- | ---------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 1   | Konflik diselesaikan tanpa kehilangan kode kedua sisi      | Lulus. Empat berkas konflik dibandingkan dengan tiap cabang asal: yang tidak ada di hasil hanya komentar yang sengaja diubah dan satu baris `Carbon::now('UTC')->toImmutable()` yang memang digantikan PREM-002. Tiga method resolver, tiga limiter, dan tiga alias ada. |
| 2   | Tidak ada perubahan logika aplikasi selain konflik dan T-1 | Lulus. Tiga commit terakhir hanya mengubah di `app/`: komentar `UpdateSchoolRequest.php` dan aturan `q` pada `ListStudentsRequest.php`; sisanya test, `.env.example`, skrip, dokumen. Isi cabang ter-push sama dengan hasil prosedur ulang saya.                         |
| 3   | Suite penuh lokal 0 gagal                                  | Lulus menurut laporan Pemilik: 1040 lulus, 4 dilewati, 0 gagal (7318 assertion, 429,06 dtk). Tidak dijalankan ulang oleh pemeriksa.                                                                                                                                      |
| 4   | Tidak ada password atau rahasia di repo                    | Lulus. Pemindaian baris tambahan sejak `e98fc26` (URL database, token JWT, host Supabase, pola password): hanya contoh perintah ber-`'...'` pada komentar skrip. `.env` tidak ter-track. Pemindaian berbasis pola.                                                       |
| 5   | `PAYMENT_FAKE_ENABLED` tidak ada di Production             | **Belum terverifikasi.** Kode hanya melayani `fake` bila `PAYMENT_GATEWAY=fake`, `PAYMENT_FAKE_ENABLED=true`, dan secret terisi (`config/payment.php`), jadi aman selama variabel itu tidak diisi di Production. Nilai di dashboard Vercel perlu diperiksa Pemilik.      |

## Sisa sebelum DONE

Selesai: `CORS_ALLOWED_ORIGINS` Preview berisi Guru, Kepala Sekolah, Siswa (`anak-tumbuh-fe`), dan Super Admin (`anak-tumbuh-superadmin`); alamat `PAYMENT_RETURN_URL` sementara memakai aplikasi Siswa yang sama.

1. FE mengonfirmasi alias atau URL BE uji terbaru (dikerjakan tim FE; tidak dapat diperiksa dari akun ini).
2. Login dari tiap aplikasi FE ke BE uji diuji. Smoke test memakai `curl` tanpa header `Origin`, jadi preflight CORS belum terbukti.
3. Nilai variabel Preview/Production di dashboard Vercel (terutama `PAYMENT_FAKE_ENABLED` tidak ada di Production) diperiksa Pemilik.
4. T-6 (paritas `qr_pending_count` dan audit `student_create` non-blocking) dikerjakan di FEAT-TEST-001.
