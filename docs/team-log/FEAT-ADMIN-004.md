# FEAT-ADMIN-004 — Log

**Status:** kode, test, hasil lokal, dan pemeriksaan pembanding selesai, sudah di-push (`28f2b87`); **belum DONE** karena AC (6) belum penuh: 3 test lama gagal (FEAT-INTEG-001) dan Tugas FE belum diperbarui. **PIC:** pengembang backend tunggal · **Tanggal:** 13 Des 2026 · **Cabang:** `deploy/feat-admin-004`. **Dependensi:** FEAT-PREM-001, FEAT-ADMIN-001, keputusan K2.

## Dikerjakan

Filter `school_id`, `rombel_id`, `q`, `premium` serta `premium_sources` dan `rombel` pada `GET /students` untuk Super Admin. Detail di `docs/addendum/FEAT-ADMIN-004.md`.

## STATUS EKSEKUSI

**Hasil lokal (PHP 8.3.30):**

- `php artisan test`: **824 passed, 3 failed, 1 skipped** (5882 assertions, 426.64s). Tiga kegagalan berasal dari kontrak/komentar lintas-fitur yang dijadwalkan untuk `FEAT-INTEG-001` (lihat bagian Temuan).
- `RUN_PERF=1 php artisan test tests/Feature/Student/StudentListPerfProbeTest.php` (10.000 siswa): **PASS** (1 passed, 390 assertions, 64.85s); seluruh kasus di bawah 100 ms:
    - tanpa filter (10000): median 23.2 ms, p95 29.7 ms
    - halaman jauh (500) (10000): median 25.9 ms, p95 30.8 ms
    - `per_page=100` (10000): median 57.1 ms, p95 72.1 ms
    - `school_id` (500): median 22.9 ms, p95 42.4 ms
    - `rombel_id` (25): median 21.3 ms, p95 35.2 ms
    - `q` nama (1250): median 48.2 ms, p95 63.4 ms
    - `q` NISN (10): median 79.7 ms, p95 97.7 ms
    - `q` tanpa hasil (0): median 39.6 ms, p95 49.6 ms
    - `premium=active` (2324): median 36.0 ms, p95 53.2 ms
    - `premium=inactive` (7676): median 36.3 ms, p95 52.5 ms
    - `premium=inactive jauh` (7676): median 36.7 ms, p95 51.7 ms
    - `q` + `premium=inactive` (856): median 58.3 ms, p95 95.2 ms
    - `school_id+q+premium` (46): median 33.8 ms, p95 50.3 ms

Pembanding sandbox saja (PHP 8.3.6, PostgreSQL 16):

- Test baru: 12 (`StudentListSuperAdminTest`) + 2 (`PremiumListFilterEquivalenceTest`) lulus; 12 di antaranya gagal bila kode fitur dicabut (2 yang lulus adalah test regresi).
- Suite penuh: 814 lulus, 1 dilewati (probe), 11 gagal. 8 gagal lingkungan (`Deploy\TrustedProxies*`, `Security\EnforceHttpsTest`); 3 juga gagal pada basis gabungan tanpa patch ini (lihat Temuan).
- Uji mutasi predikat premium (`>=`, tanpa `is_active`, tanpa `status = active`, tanpa `IS NOT NULL`): tertangkap. Membuang mikrodetik tidak tertangkap dan memang setara, karena kolom `timestamp(0)`.
- Probe 10.000 siswa (20 sekolah x 20 rombel x 25), 30 kali per kasus, median ms: tanpa filter 8; halaman 500 9; `per_page=100` 17; `school_id` 8; `rombel_id` 9; `q` nama 12; `q` NISN 15; `premium` 9 sampai 11; `q`+`premium` 12.

## Temuan (gabungan prem-001 + admin-001, bukan dari task ini; untuk FEAT-INTEG-001)

1. `PremiumEndpointsTest` "premium until bukan fillable...": komentar di `UpdateSchoolRequest.php` memuat teks `premium_until`.
2. `SchoolKecamatanKabupatenTest` "kolom ... tanpa premium until": kolom `premium_until` kini ada.
3. `SchoolKecamatanKabupatenTest` "urutan field ...": masih mengharapkan `kabupaten` paling akhir; urutan yang ditetapkan `kecamatan, kabupaten, premium_until`.

## Tabel review (pemeriksaan pembanding oleh Claude; bukan review independen)

Diperiksa 13 Des 2026 terhadap commit `28f2b87` (basis `fc07b28` = `b4ac975` + `a877add`). Pemeriksa sama dengan penulis kode.

| # | Pemeriksaan | Hasil |
| --- | --- | --- |
| 1 | Berkas DILARANG tidak disentuh; tanpa migration, endpoint, dependensi | Lulus. `fc07b28..28f2b87` = 11 berkas; tidak ada migration, route, composer, import, ranking, payment, atau QR. `store()` dan `createScope()` tidak berubah. |
| 2 | `PremiumResolver` hanya ditambah metode | Lulus. +35 baris, 0 dihapus. |
| 3 | Kesetaraan filter premium dengan `evaluate()` | Lulus. `PremiumListFilterEquivalenceTest` (lokal); uji mutasi di sandbox. |
| 4 | Role lain tidak berubah | Lulus. `role_lain_parameter_diabaikan_dan_hasil_tidak_berubah` (lokal). |
| 5 | Jumlah query tetap | Lulus. `jumlah_query_tetap_saat_jumlah_baris_naik` (lokal). |
| 6 | Wildcard `q` di-escape | Lulus. `filter_q_membaca_wildcard_secara_harfiah` (lokal). |
| 7 | Satu asersi lama yang diubah hanya untuk Super Admin | Lulus. Asersi role lain sama, dipindah ke cabang `else`. |
| 8 | Test lokal hijau | **Belum penuh.** 824 lulus, 3 gagal (bawaan gabungan, lihat Temuan), 1 dilewati. |

## Sisa sebelum DONE

1. Tiga test pada Temuan diperbaiki di FEAT-INTEG-001, lalu suite penuh diulang.
2. Tugas FE (FE-ADMIN-001, FE-PREM-005) diperbarui: parameter baru, `premium_sources`, `rombel`.

Catatan: median `q` NISN lokal 79,7 ms (p95 97,7 ms), di bawah ambang median 100 ms; indeks trigram belum diperlukan.
