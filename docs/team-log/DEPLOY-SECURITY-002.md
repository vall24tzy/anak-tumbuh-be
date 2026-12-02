# DEPLOY-SECURITY-002 — Log

**Status:** test penjaga dan pembaruan addendum selesai ditulis; **`php artisan test` penuh belum dijalankan** (menunggu Orang 1 di lokal). Menunggu review silang Orang 2. Belum DONE.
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
- Eksekusi di Laravel/PHPUnit nyata: sandbox tidak punya `vendor/` (composer diblokir), jadi test belum jalan lewat `php artisan test`. Mohon Orang 1 menjalankan `php artisan test --filter=ConcurrencyExposureGuardTest` lalu suite penuh (baseline 695 passed; diharapkan 698).
- Cakupan penjaga hanya `app/` dan `routes/` (sesuai AC). `bootstrap/`, `config/`, dan `database/` tidak dipindai; pemakaian lewat nama kelas yang dirakit dari string tidak terdeteksi.
- `docs/ops/security-001-env.md` (syarat 2 menyebut dua tes penjaga) tidak diubah karena di luar daftar berkas task dan dibaca oleh `FrameworkAdvisoryGuardTest`; usul: perbarui saat DEPLOY-DOC-001.

## Review silang (Orang 2, lewat `git archive`)
| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Hanya test dan dokumen yang berubah (`git diff --stat`) | |
| 2 | `php artisan test` penuh hijau | |
| 3 | Pesan gagal merujuk isu 16 dan addendum | |
| 4 | Addendum bagian 5 syarat 5 sesuai AC 5 | |
