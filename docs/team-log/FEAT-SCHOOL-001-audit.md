# FEAT-SCHOOL-001 (bagian audit) — Log

**Status:** kode, test, dan dokumen selesai ditulis; **test belum dijalankan** (lihat STATUS EKSEKUSI). Menunggu `php artisan test` di lokal Orang 1, lalu review silang Orang 2. **PIC:** Orang 1 · **Cabang:** `deploy/feat-school-001-audit` (berangkat dari `deploy/feat-school-001` commit 54e1637, ditambah merge `origin/feat/audit-001` commit 5a1eba3). Bagian non-audit: lihat `FEAT-SCHOOL-001.md`.

## Dikerjakan
Menulis audit `school_kecamatan_update` dan `school_kabupaten_update` pada `PATCH /schools/{id}`, memakai parameter entity yang disediakan FEAT-AUDIT-001: `record($actor, $action, null, AuditLog::ENTITY_SCHOOL, $school->id)`. Satu baris per field yang berubah, hanya bila nilainya benar-benar berubah (D-14), ditulis setelah transaksi simpan commit. `school_name_update` tidak diubah (tetap tanpa `entity_*`). `POST /schools` tetap tidak menulis audit.

Berkas:
- `app/Services/School/SchoolService.php` (`update()`: tiga flag berubah dihitung sebelum `save()`, dua panggilan audit baru, import `AuditLog`, docblock penanda TERTUNDA diganti).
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
**Belum dijalankan.** Dibuat di sandbox yang tidak punya `vendor/` (composer dan packagist tidak dapat dijangkau), jadi `php artisan test` tidak dapat dijalankan; hanya `php -l` yang dijalankan. Uji mutasi juga belum dilakukan. Yang wajib dijalankan di lokal Orang 1 (lampirkan hasil lengkap):

1. `php artisan test --filter=SchoolKecamatanKabupatenAuditTest` (diharapkan 14 passed).
2. `php artisan test --filter=SchoolKecamatanKabupatenTest` dan test sekolah lain tetap hijau.
3. `php artisan test` penuh. Perkiraan: 718 (basis SCHOOL-001) + 8 (test FEAT-AUDIT-001) + 14 = **740 passed**.

Opsional (uji mutasi, satu menit masing-masing, batalkan dengan `git checkout -- app/`): (a) hapus pemanggilan audit kabupaten, (b) ganti `$kecamatanChanged` menjadi `$school->isDirty('kecamatan')` yang dihitung SETELAH `save()` (selalu false), (c) pindahkan panggilan audit ke dalam closure `DB::transaction`. Masing-masing harus membuat minimal satu test gagal.

## Catatan rilis
- Migration FEAT-AUDIT-001 (kolom `entity_type` dan `entity_id` pada `audit_logs`) harus jalan SEBELUM deploy kode ini. Guard `Schema::hasTable` tidak mengecek kolom: kode ini pada tabel tanpa kolom itu gagal menulis audit wilayah secara diam-diam (peringatan di log, non-blocking).
- Production/Preview Supabase: migrasi lewat session pooler 5432 (`DB_DIRECT_URL`), bukan transaction pooler 6543.
- Urutan merge ke `deploy/vercel-pilot`: FEAT-AUDIT-001, lalu FEAT-SCHOOL-001 (bagian non-audit), lalu cabang ini. Cabang ini sudah memuat merge `origin/feat/audit-001`, jadi bila audit di-merge lebih dulu, tidak ada konflik tambahan.

## Review silang (Orang 2)
| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Hanya berkas task ini yang berubah (`git diff --stat` terhadap `deploy/feat-school-001` setelah audit-001 di-merge) | |
| 2 | `php artisan test` penuh hijau | |
| 3 | Flag berubah dihitung sebelum `save()` dan audit ditulis setelah commit, di luar closure transaksi | |
| 4 | `school_name_update` tetap tanpa `entity_*`; `POST /schools` tetap tanpa audit | |
| 5 | Tidak ada perubahan `AuditLogService`, `AuditLog`, atau `audit_logs` | |
