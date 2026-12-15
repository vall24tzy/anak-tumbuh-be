# FEAT-QR-002 — Log

**Status:** kode, test, dan dokumen selesai; hasil test lokal pengguna lulus (lihat STATUS EKSEKUSI). Belum DONE sampai direview dan di-merge. **PIC:** BE-2 (akun paralel) · **Tanggal:** 14 Des 2026 · **Cabang:** `deploy/feat-qr-002`, dibuat dari `deploy/feat-admin-001` (`a877add`).

## Dikerjakan

Dasar: keputusan Pemilik 14 Des 2026 (SoT-Amendment-FEAT-KARTU-02): label kelas pada kartu QR berformat "Kelas 5 · Cendekia" (`grade_level` + nama rombel). `POST /rombels/{rombel_id}/qr-cards` kini memuat `data.rombel {id, name, grade_level}` untuk Teacher dan Super Admin. `grade_level` integer, sama dengan `rombels.grade_level`, diambil dari model rombel yang sudah dimuat (tanpa query tambahan). `school`, `cards`, `meta`, dan urutan field lain tidak berubah. Tanpa migrasi, tanpa endpoint baru, tanpa dependensi composer. Kartu satuan tidak butuh perubahan BE.

Berkas: `app/Services/Student/QrCardService.php` (satu baris respons); `tests/Feature/Student/QrCardsTest.php` dan `tests/Feature/Student/SuperAdminQrTest.php`; `docs/addendum/FEAT-QR-001.md` (bagian 3); log ini.

## Perubahan pada asersi yang sudah ada (perlu keputusan Anda)

Instruksi tugas: hanya tambah asersi, jangan ubah yang ada. Satu asersi lama TIDAK BISA dipertahankan: `QrCardsTest::teacher_own_active_rombel_200_dengan_struktur_urutan_dan_meta` memakai `assertSame(['id' => ..., 'name' => 'VII-A'], data.rombel)` pada seluruh isi objek, sehingga pasti gagal begitu `grade_level` ditambahkan. Perubahan minimal: menambahkan `'grade_level' => 7` (nilai bawaan fixture `fxRombel`) pada array yang diharapkan. Tidak ada asersi lain yang diubah atau dihapus. Bila Anda lebih suka asersi lama dipertahankan apa adanya, itu tidak mungkin tanpa membuat test gagal; pilihan lain hanya melonggarkannya (mis. `assertSame` pada `id` dan `name` terpisah), yang tidak saya lakukan.

## Diperiksa (test baru, 4)

- `QrCardsTest`: `data.rombel` kunci `id, name, grade_level`; `grade_level` bertipe integer dan sama dengan kolom (rombel diubah ke 5, berbeda dari bawaan fixture 7); `data` tetap `rombel, school, cards`; `school` dan `meta` tidak berubah. Jumlah query ke tabel `rombels` tepat 1 dan sama untuk kelas 2 siswa dan 5 siswa dengan `grade_level` berbeda (tidak per baris, tidak ada query tambahan).
- `SuperAdminQrTest`: sama untuk Super Admin (bentuk kunci identik dengan Teacher; nilai 6 untuk rombel sekolah lain, 5 untuk Teacher); jumlah query `rombels` tepat 1 dan tidak bergantung jumlah siswa.

Catatan tentang "jumlah query tidak naik": yang dikunci adalah query ke tabel `rombels` (tepat 1, diukur pada kode `a877add` sebelum perubahan: 1) dan bahwa angkanya tidak bergantung jumlah siswa. Total query endpoint tidak dikunci karena ikut berubah bila fitur lain digabung (mis. audit, middleware).

## STATUS EKSEKUSI

- **Lokal (PHP 8.3.30), dijalankan pengguna 14 Des 2026 pada `deploy/feat-qr-002` (basis `a877add`):** `QrCardsTest` + `SuperAdminQrTest` 40 passed (273 assertions); suite penuh `php artisan test` 758 passed (4825 assertions), 0 gagal, 226,71 dtk. Sesuai perkiraan (754 + 4 test baru). Hasil ini dilaporkan pengguna; tidak dijalankan ulang oleh pemeriksa.
- **Sandbox (hanya pembanding; PHP 8.3.6, PostgreSQL 16).** Sandbox terbukti menjalankan test pada `a877add` sebelum perubahan: `QrCardsTest` + `SuperAdminQrTest` 36 passed (251 assertions). Sesudah perubahan:
  - kedua berkas: **40 passed (273 assertions)** (36 lama + 4 baru);
  - `tests/Feature/Student`: 157 passed (1174 assertions);
  - suite penuh: **750 passed, 8 gagal (4810 assertions)**; delapan itu kelompok lingkungan `Deploy\TrustedProxiesDisabledTest`, `Deploy\TrustedProxiesEnabledTest`, `Security\EnforceHttpsTest`, kelompok yang sama yang gagal di sandbox pada kode asli. Suite penuh pada `a877add` murni (tanpa perubahan) tidak saya jalankan di sandbox.
  - Uji mutasi (kode diubah sengaja, lalu dikembalikan): tanpa `grade_level` -> 3 gagal (asersi lama yang diperbarui + 2 test bentuk; 2 test query tetap lulus, memang tidak menilai bentuk); `grade_level` lewat query tambahan -> 2 gagal (test query kedua berkas); `grade_level` bertipe string -> 3 gagal.
- **Belum terbukti:** konsumsi FE (label kartu); addendum Contract kartu QR sekelas bagian 1.4 di luar repo (lihat bawah).

## Keputusan/tindak lanjut untuk Anda

1. Setujui perubahan satu asersi lama di atas.
2. Addendum Contract `API-Contract-v1_3-Addendum-FEAT-QR-Cards-School.md` bagian 1.4 (berkas itu tidak ada di repo ini, di luar daftar boleh disentuh) masih menulis `data.rombel {id, name}`. Perbarui saat FEAT-DOC-002 (Contract v1.4); contoh JSON di bagian 1.4 juga perlu `"grade_level": 7`.
3. Urutan merge: sesudah `deploy/feat-admin-001` (`a877add`), sebelum `deploy/feat-admin-002` (sesuai handoff v3).

## Tabel review (pemeriksaan pembanding; dikosongkan untuk pemeriksa)

| # | Butir | Hasil | Bukti |
|---|---|---|---|
|  |  |  |  |
