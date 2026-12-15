# FEAT-SCHOOL-001 (bagian audit) — Log

**Status:** kode, test, dan dokumen selesai ditulis; **test lulus di lokal Orang 1** (lihat STATUS EKSEKUSI). Menunggu review silang Orang 2. **PIC:** Orang 1 · **Cabang:** `deploy/feat-school-001-audit` (berangkat dari `deploy/feat-school-001` commit 54e1637, ditambah merge `origin/feat/audit-001` commit 5a1eba3). Bagian non-audit: lihat `FEAT-SCHOOL-001.md`.

## Dikerjakan

Menulis audit `school_kecamatan_update` dan `school_kabupaten_update` pada `PATCH /schools/{id}`, memakai parameter entity yang disediakan FEAT-AUDIT-001: `record($actor, $action, null, AuditLog::ENTITY_SCHOOL, $school->id)`. Satu baris per field yang berubah, hanya bila nilainya benar-benar berubah (D-14), ditulis setelah transaksi simpan commit. `school_name_update` tidak diubah (tetap tanpa `entity_*`). `POST /schools` tetap tidak menulis audit.

Berkas:

- `app/Services/School/SchoolService.php` (`update()`: tiga flag berubah dihitung sebelum `save()`, dua panggilan audit baru, import `AuditLog`, docblock penanda TERTUNDA diganti).
- `app/Http/Controllers/V1/School/SchoolController.php` (hanya teks pesan sukses PATCH menjadi "Data sekolah berhasil diubah", susulan F-4 review silang SCHOOL-001 non-audit; pesan 403 di `SchoolService` ikut disesuaikan).
- `tests/Feature/School/SchoolKecamatanKabupatenAuditTest.php` (baru, 14 test).
- `tests/Feature/School/SchoolKecamatanKabupatenTest.php` (hanya komentar yang usang; tidak ada asersi yang berubah).
- `docs/addendum/FEAT-SCHOOL-001.md` (bagian 3 diganti dengan perilaku audit, bagian 4 ditambah urutan rilis) dan `docs/team-log/FEAT-SCHOOL-001.md` (tiga hunk kecil yang menunjuk ke berkas ini).

Tidak diubah: `AuditLogService`, `AuditLog`, migration `audit_logs`, route, request, resource, dan test FEAT-AUDIT-001.

## Diperiksa

- Seluruh asersi `AuditLog::count()` dan `AuditLog::where('action', ...)` di test sekolah yang sudah ada dibaca: hanya POST dan jalur gagal yang memakai hitungan total, dan `perubahan_name_bersama_kecamatan...` memakai hitungan per action. Tidak ada asersi yang bertentangan dengan perilaku baru.
- Pemanggil `record()` lain tidak tersentuh.
- `php -l` pada ketiga berkas PHP yang berubah: tanpa galat sintaks (PHP 8.3.6).

Test baru (14) memeriksa: hanya kecamatan berubah (satu baris, actor, target null, `entity_type` 'school', `entity_id` benar, tidak ada baris lain); hanya kabupaten; name + kecamatan + kabupaten sekaligus (tiga baris, `school_name_update` dengan `entity_*` NULL); name saja (hanya `school_name_update`); name sama dengan wilayah berubah; nilai sama termasuk setelah trim; null ke null dan `""` ke null; hapus nilai lewat `null` dan `""`; isi nilai dari null; riwayat tertelusur per sekolah lewat `entity_type`/`entity_id`; 401/403/404 tanpa baris audit; 422 (101 karakter, tanpa ketiga field, `protected_field`, `name` null, nama duplikat) tanpa baris audit dan nilai wilayah tidak tersimpan; `POST /schools` tanpa audit; dan audit ditulis setelah commit (service pengganti merekam `DB::transactionLevel()` saat `record()` dipanggil dan harus sama dengan tingkat sebelum request).

## STATUS EKSEKUSI

Dijalankan di lokal Orang 1 (terminal λ, PHP 8.3, 4 Des 2026):

- `php artisan test --filter=SchoolKecamatanKabupatenAuditTest`: 14 passed (95 assertions).
- `php artisan test` penuh: **740 passed (4673 assertions)**, 0 gagal, durasi 170,84 dtk. Cocok dengan perkiraan 718 + 8 (FEAT-AUDIT-001) + 14.
- Test sekolah lama (`SchoolKecamatanKabupatenTest` dan lainnya) tercakup dalam suite penuh dan hijau.
- Susulan 290f11c (dua teks pesan dan dokumen): `php artisan test --filter=SchoolKecamatanKabupaten` = 37 passed (326 assertions) di lokal Orang 1. Suite penuh pasca-susulan: lihat baris 2 tabel review (hasil Pemilik).
- Uji mutasi (opsional) belum dilakukan.

## Catatan rilis

- Migration FEAT-AUDIT-001 (kolom `entity_type` dan `entity_id` pada `audit_logs`) harus jalan SEBELUM deploy kode ini. Guard `Schema::hasTable` tidak mengecek kolom: kode ini pada tabel tanpa kolom itu gagal menulis audit wilayah secara diam-diam (peringatan di log, non-blocking).
- Production/Preview Supabase: migrasi lewat session pooler 5432 (`DB_DIRECT_URL`), bukan transaction pooler 6543.
- Urutan merge ke `deploy/vercel-pilot`: FEAT-AUDIT-001, lalu FEAT-SCHOOL-001 (bagian non-audit), lalu cabang ini. Cabang ini sudah memuat merge `origin/feat/audit-001`, jadi bila audit di-merge lebih dulu, tidak ada konflik tambahan.

## Review silang (Orang 2, 5 Des 2026): OK, tanpa temuan yang menahan kode
Laporan lengkap: `FEAT-SCHOOL-001-audit-review-silang.md` (Orang 2). Dibaca dari diff 955 baris pada 12 berkas, cabang `deploy/feat-school-001-audit` commit 290f11c.

| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Hanya berkas task ini yang berubah (`git diff --stat` terhadap `deploy/feat-school-001`, setelah audit-001 di-merge) | **OK.** Dua belas berkas: lima dari merge audit-001 (`AuditLog.php`, `AuditLogService.php`, migration `audit_logs`, `AuditLogEntityColumnsTest`, team log `FEAT-AUDIT-001`) dan tujuh milik task ini (`SchoolService`, `SchoolController` hanya teks pesan, addendum `FEAT-SCHOOL-001`, team log `FEAT-SCHOOL-001`, team log `FEAT-SCHOOL-001-audit`, `SchoolKecamatanKabupatenAuditTest` baru, `SchoolKecamatanKabupatenTest` hanya komentar). Tidak ada berkas di luar cakupan. |
| 2 | `php artisan test` penuh hijau | **OK.** Lokal Orang 1: 740 passed (4673 assertions), 0 gagal; filter 14 passed (95 assertions). Hasil Pemilik (folder deploy tanpa `.env`, variabel sesi diisi manual; label warning karena itu, bukan kegagalan test): 735 warnings, 5 passed (4673 assertions), 0 gagal (740 tes). Konsistensi angka: 718 + 8 + 14 = 740 tes; 4555 + 23 + 95 = 4673 assertion. |
| 3 | Flag berubah dihitung sebelum `save()`; audit ditulis setelah commit, di luar closure transaksi | **OK.** `$nameChanged`, `$kecamatanChanged`, `$kabupatenChanged` dihitung dengan `isDirty()` sebelum penyimpanan; ketiga `record()` berada sesudah blok transaksi. Ada test `audit_ditulis_setelah_transaksi_simpan_commit_bukan_di_dalam_closure_transaksi`. |
| 4 | `school_name_update` tetap tanpa `entity_*`; `POST /schools` tetap tanpa audit | **OK.** `record($actor, 'school_name_update')` tidak berubah; `store()` tidak ada di diff; test `post_schools_tetap_tidak_menulis_audit_walau_kecamatan_dan_kabupaten_dikirim`. |
| 5 | Tidak ada perubahan `AuditLogService`, `AuditLog`, atau `audit_logs` oleh task ini | **OK, dibuktikan.** Isi tambahan keempat berkas audit-001 dibandingkan baris demi baris dengan patch FEAT-AUDIT-001 asli: identik; satu-satunya beda adalah team log `FEAT-AUDIT-001`. |

Tindak lanjut catatan reviewer:
- **F-1** (daftar berkas tidak lengkap): `SchoolController.php` ditambahkan ke bagian Berkas.
- **F-2** (tindak lanjut F-1 sampai F-5 hanya ada di cabang audit): diterima; merge sebagai satu kesatuan, `deploy/feat-school-001-audit` sesudah FEAT-AUDIT-001, lalu `deploy/feat-qr-001`.
- **F-3** (susulan `feat/audit-001`: paragraf team log dan komentar STATUS EKSEKUSI): dikerjakan Orang 2 di `feat/audit-001`; ditarik ke cabang ini setelah masuk (hanya dokumen dan komentar, tidak konflik).
- **F-4** (uji mutasi, opsional): _belum dilakukan_. Dua percobaan: pindahkan satu panggilan audit ke dalam closure transaksi (test `audit_ditulis_setelah_transaksi...` harus gagal), dan hapus `AuditLog::ENTITY_SCHOOL` dari satu panggilan (test identitas harus gagal). Hasil: _(isi setelah dijalankan)_.
