# FEAT-SCHOOL-001 (bagian non-audit) — Log

**Status:** kode, test, dan dokumen selesai ditulis; menunggu review silang Orang 2. Bagian audit **belum dikerjakan** (menunggu FEAT-AUDIT-001), jadi task ini belum DONE. **PIC:** Orang 1 · **Tanggal:** 2 Des 2026 · **Cabang:** `deploy/feat-school-001`.

## Dikerjakan
Menambah kolom `kecamatan` dan `kabupaten` pada sekolah, diisi dan diubah Super Admin. Migration baru membuat dua kolom varchar(100) nullable. `POST /schools` menyimpan keduanya, `PATCH /schools/{id}` menerima `name`, `kecamatan`, dan `kabupaten` (minimal satu, hanya yang dikirim yang berubah, `null` atau `""` menghapus nilai), dan `SchoolResource` menampilkan keduanya di akhir objek. Model `School` diubah agar kedua kolom masuk `$fillable`, kalau tidak nilai dari POST terbuang tanpa galat. `premium_until` dan audit tidak disentuh.

Berkas: migration baru; `School`; `CreateSchoolRequest`; `UpdateSchoolRequest`; `SchoolService` (`update()` hanya mengisi field yang dikirim); `SchoolResource`; test baru `tests/Feature/School/SchoolKecamatanKabupatenTest.php` (23 test); `docs/addendum/FEAT-SCHOOL-001.md`.

## Keputusan `$fillable`
FINAL per errata 9f9334 (bagian 1): `kecamatan` dan `kabupaten` masuk `School::$fillable`; hanya `premium_until` di luar.

## Diperiksa
Test baru memeriksa: skema (varchar 100, nullable, tanpa `premium_until`), `$fillable`; POST dengan dan tanpa kedua field, nilai benar-benar tersimpan di database, `""` menjadi null, 100 karakter diterima dan 101 ditolak, dan tidak ada baris `audit_logs` setelah POST; PATCH hanya name, hanya kecamatan, hanya kabupaten, kombinasi, `null` dan `""` menghapus nilai, tanpa ketiganya 422, `name` null atau kosong tetap 422, field lain (`address`, `logo`, `logo_path`, `premium_until`, dan lain-lain) 422 `protected_field` tanpa perubahan; role selain Super Admin 403, tanpa token 401, id tidak ada 404; sekolah lama dengan kolom null tetap berfungsi; urutan field resource; audit `school_name_update` tetap tepat satu baris saat name berubah.

## STATUS EKSEKUSI
Dijalankan di sandbox (PHP 8.3.6, PostgreSQL 16, `vendor/` dari `composer.lock`), bukan di komputer Orang 1.
- Test baru: 23 passed (231 assertions). Test sekolah yang sudah ada: 198 passed bersama test baru.
- Uji mutasi: test gagal pada lima kesalahan yang sengaja dibuat (kolom keluar dari `$fillable`, `required_without` menggantikan `array_key_exists`, service membaca `$data['name']` langsung, `premium_until` ikut di resource, POST menulis audit).
- Migration up, down, lalu up lagi: kolom ada, hilang, ada lagi.
- Suite penuh: kode asli (tanpa perubahan ini) 8 gagal, 687 lulus; dengan perubahan ini 8 gagal yang sama persis, 710 lulus (selisih tepat 23 test baru). Kedelapan yang gagal ada di `Deploy\TrustedProxies*Test` dan `Security\EnforceHttpsTest`, gagal juga pada kode asli di sandbox (kemungkinan karena `.env` sandbox), dan hijau di lokal Orang 1 pada baseline sebelumnya. Belum dijalankan di lokal Orang 1.

## Belum dikerjakan: test audit yang TERTUNDA (FEAT-AUDIT-001)
- `school_kecamatan_update` dan `school_kabupaten_update` hanya ditulis saat nilai berubah; nilai sama (setelah normalisasi) tanpa baris audit.
- Satu baris per field yang berubah (dua field berubah, dua baris).
- Kedua action mengisi `entity_type = 'school'` dan `entity_id` = id sekolah yang benar, `actor_user_id` = Super Admin, `target_user_id` null.
- `school_name_update` tetap tanpa `entity_*`.
- Request gagal (403, 404, 422) tidak menghasilkan baris audit.

## Hal yang perlu diketahui
- Sampai FEAT-AUDIT-001 selesai, perubahan kecamatan dan kabupaten tidak tercatat di audit. Jangan dirilis ke production sebelum audit menyusul.
- Pesan sukses controller ("Nama sekolah berhasil diubah") dan pesan 403 service ("mengubah nama sekolah") tidak diubah walau endpoint kini juga mengubah kecamatan dan kabupaten. Tidak memengaruhi kontrak; bisa dirapikan kemudian.
- Dokumen yang tidak diubah di task ini: `docs/authorization-matrix.md` dan API Contract (penggabungan v1.4).

## Review silang (Orang 2)
| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Hanya berkas task ini yang berubah (`git diff --stat`) | |
| 2 | `php artisan test` penuh hijau | |
| 3 | Aturan "minimal salah satu" memakai `array_key_exists`, bukan `required_without` | |
| 4 | `premium_until` tidak ada di `$fillable`, `$allowed`, resource, maupun migration | |
| 5 | Tidak ada perubahan `AuditLogService`, `AuditLog`, atau `audit_logs` | |
