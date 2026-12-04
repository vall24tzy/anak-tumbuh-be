# DEPLOY-SECURITY-002 — Log

**Status:** test penjaga dan pembaruan addendum selesai; suite penuh sudah dijalankan Orang 1 (698 passed, 4345 assertion, 0 gagal) dan oleh reviewer Orang 2 (0 gagal; 693 warning karena `.env` tidak ada di folder uji, pembanding `deploy/vercel-pilot` 690 warning, lihat catatan N-5 di laporan review). Review silang Orang 2 selesai: OK, tanpa temuan yang menahan. Menunggu merge oleh Pemilik. Belum DONE sampai di-merge.
**PIC:** Orang 1 · **Tanggal:** 2 Des 2026 · **Dependency:** DEPLOY-SECURITY-001 (selesai, sudah di-merge).
**Sifat perubahan:** hanya test dan dokumen. Tidak ada perubahan kode aplikasi, endpoint, skema, `composer.json`, atau `composer.lock`.

## Dikerjakan
1. `tests/Feature/Security/ConcurrencyExposureGuardTest.php` (3 test), pola `MailExposureGuardTest`:
   - `app_dan_routes_tidak_memakai_concurrency`: gagal bila `app/` atau `routes/` memakai `Concurrency::`, `Illuminate\Concurrency\*` atau `Illuminate\Support\Facades\Concurrency`, `ConcurrencyManager`, atau alias `app('concurrency')` / `resolve('concurrency')`. Komentar dan docblock dibuang lewat tokenizer.
   - `id_advisory_untuk_pesan_gagal_terbaca_dari_dokumen`: ID advisory dibaca dari baris isu 16 di addendum, dan wajib memuat `CVE-2026-128083`.
   - `pola_penjaga_mendeteksi_concurrency_dan_tidak_salah_tandai`: 9 contoh positif, 9 contoh negatif (termasuk komentar, `Process::pool`, variabel `$concurrency`, `ConcurrencyException`).
   - Pesan gagal menyebut isu 16, CVE/GHSA, versi perbaikan (12.71.0 / 13.40.0), dan merujuk addendum bagian 3b serta bagian 5 syarat 5.
2. `docs/addendum/DEPLOY-SECURITY-001.md`: bagian 5 syarat 5 diperbarui (AC 5). Dua baris lain ikut disesuaikan agar tidak usang: baris isu 16 di tabel 3b (sebelumnya "Belum ada tes penjaga") dan syarat 2 (daftar tes penjaga).

## Diperiksa
- `php -l` pada berkas test: tanpa galat sintaks (PHP 8.3.6 di sandbox).
- Logika test dijalankan dengan harness mandiri (stub `TestCase`, `base_path`, `app_path`) terhadap kode repo asli dari `deploy/vercel-pilot`: ketiga test lulus, nol temuan di `app/` dan `routes/`.
- Uji mutasi pada salinan repo: file tiruan di `app/` yang memakai facade `Concurrency` membuat test pertama gagal, dengan pesan yang benar, nomor baris, dan label; komentar `// Concurrency::run` tidak dihitung. Dokumen tanpa baris isu 16 membuat test kedua gagal.

## Belum diperiksa
- Eksekusi di Laravel/PHPUnit nyata: SUDAH. Orang 1 di lokal (terminal λ, PHP 8.3.30): `php artisan test --filter=ConcurrencyExposureGuardTest` = 3 passed (21 assertion); suite penuh = 698 passed (4345 assertion), 0 gagal. Reviewer Orang 2 menjalankan sendiri (3 Des 2026): 0 gagal, 4345 assertion yang sama.
- Cakupan penjaga hanya `app/` dan `routes/` (sesuai AC). `bootstrap/`, `config/`, dan `database/` tidak dipindai; pemakaian lewat nama kelas yang dirakit dari string tidak terdeteksi.
- `docs/ops/security-001-env.md` (syarat 2 menyebut dua tes penjaga) tidak diubah karena di luar daftar berkas task dan dibaca oleh `FrameworkAdvisoryGuardTest`; usul: perbarui saat DEPLOY-DOC-001.

## Review silang (Orang 2, lewat `git archive`) — OK, tanpa temuan yang menahan
Laporan lengkap: `DEPLOY-SECURITY-002-review-silang.md` (Orang 2, 3 Des 2026).

| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Hanya test dan dokumen yang berubah (`git diff --stat`) | **OK.** Tiga berkas: addendum SECURITY-001, team log, `ConcurrencyExposureGuardTest.php`. `composer.json` dan `composer.lock` tidak berubah. Zip arsip hanya memuat `.env.example` (tanpa `.env`). |
| 2 | `php artisan test` penuh hijau | **Hasil Orang 2 (reviewer), 3 Des 2026:** `Tests: 693 warnings, 5 passed (4345 assertions)`; **0 gagal**. PHP 8.3.30, PHPUnit 10.5.64 (sama dengan `composer.lock`). Database uji khusus lokal (`anak_tumbuh_sec002`, `DB_URL` kosong). Tiga tes baru: 3 tes, 21 assertion, tidak gagal. Pembanding `deploy/vercel-pilot` tanpa perubahan ini: `690 warnings, 5 passed (4324 assertions)` (selisih persis 3 tes dan 21 assertion). Label warning disebabkan `.env` tidak ada di folder uji, bukan oleh SECURITY-002 (N-5). **Hasil Orang 1 (lokal, terminal λ, PHP 8.3.30): `698 passed (4345 assertions)`, 0 gagal.** |
| 3 | Pesan gagal merujuk isu 16 dan addendum | **OK.** Pesan menyebut isu 16, ID advisory yang dibaca dari tabel addendum (`CVE-2026-128083` dan `GHSA-63hm-g96r-2m2q`), versi perbaikan 12.71.0 dan 13.40.0, serta addendum bagian 3b dan bagian 5 syarat 5. |
| 4 | Addendum bagian 5 syarat 5 sesuai AC 5 | **OK.** Syarat 5 diperbarui dan menyebut batas cakupan penjaga. Dua baris lain (isu 16 pada tabel 3b dan syarat 2) ikut disesuaikan, wajar. Kata-kata baris isu 16 diperjelas (N-1). |

Catatan reviewer yang tidak menahan: N-2 (pola `make('concurrency')` dan impor berkelompok beralias belum terdeteksi; dikerjakan bersama DEPLOY-DOC-001 atau lebih awal), N-4 (`docs/ops/security-001-env.md` syarat 2 masih menyebut dua tes penjaga; dicatat sebagai butir DEPLOY-DOC-001).
