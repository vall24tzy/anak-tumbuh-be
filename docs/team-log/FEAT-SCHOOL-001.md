# FEAT-SCHOOL-001 (bagian non-audit) — Log

**Status:** kode, test, dan dokumen selesai ditulis; menunggu review silang Orang 2. Bagian audit dikerjakan terpisah di cabang `deploy/feat-school-001-audit` (`docs/team-log/FEAT-SCHOOL-001-audit.md`); task ini DONE setelah kedua bagian direview dan di-merge. **PIC:** Orang 1 · **Tanggal:** 2 Des 2026 · **Cabang:** `deploy/feat-school-001`.

## Dikerjakan
Menambah kolom `kecamatan` dan `kabupaten` pada sekolah, diisi dan diubah Super Admin. Migration baru membuat dua kolom varchar(100) nullable. `POST /schools` menyimpan keduanya, `PATCH /schools/{id}` menerima `name`, `kecamatan`, dan `kabupaten` (minimal satu, hanya yang dikirim yang berubah, `null` atau `""` menghapus nilai), dan `SchoolResource` menampilkan keduanya di akhir objek. Model `School` diubah agar kedua kolom masuk `$fillable`, kalau tidak nilai dari POST terbuang tanpa galat. `premium_until` dan audit tidak disentuh.

Berkas: migration baru; `School`; `CreateSchoolRequest`; `UpdateSchoolRequest`; `SchoolService` (`update()` hanya mengisi field yang dikirim); `SchoolResource`; test baru `tests/Feature/School/SchoolKecamatanKabupatenTest.php` (23 test); `docs/addendum/FEAT-SCHOOL-001.md`.

## Keputusan `$fillable`
FINAL per `DB-Design-v1.5-Errata-FEAT.md` bagian 1: `kecamatan` dan `kabupaten` masuk `School::$fillable`; hanya `premium_until` di luar.

## Diperiksa
Test baru memeriksa: skema (varchar 100, nullable, tanpa `premium_until`), `$fillable`; POST dengan dan tanpa kedua field, nilai benar-benar tersimpan di database, `""` menjadi null, 100 karakter diterima dan 101 ditolak, dan tidak ada baris `audit_logs` setelah POST; PATCH hanya name, hanya kecamatan, hanya kabupaten, kombinasi, `null` dan `""` menghapus nilai, tanpa ketiganya 422, `name` null atau kosong tetap 422, field lain (`address`, `logo`, `logo_path`, `premium_until`, dan lain-lain) 422 `protected_field` tanpa perubahan; role selain Super Admin 403, tanpa token 401, id tidak ada 404; sekolah lama dengan kolom null tetap berfungsi; urutan field resource; audit `school_name_update` tetap tepat satu baris saat name berubah.

## STATUS EKSEKUSI
Lokal Orang 1 (terminal λ, PHP 8.3.30, `.env` ada, `DB_HOST=127.0.0.1`), 4 Des 2026:
- Cabang non-audit (`deploy/feat-school-001`, commit 54e1637): suite penuh **718 passed (4555 assertions)**, 0 gagal, 341,94 dtk. Angka 718 adalah test yang LULUS (bukan hanya jumlah test); 695 baseline ditambah 23 test baru.
- Cabang gabungan dengan audit (`deploy/feat-school-001-audit`): 740 passed (4673 assertions); lihat `FEAT-SCHOOL-001-audit.md`.
- Hasil Pemilik (dilaporkan dalam review silang Orang 2, 4 Des 2026; folder deploy tanpa `.env`, variabel sesi diisi manual): 713 warnings, 5 passed (4555 assertions), 0 gagal pada cabang non-audit; label warning karena itu, bukan kegagalan test.

Sebelumnya, di sandbox (bukan komputer Orang 1):
Dijalankan di sandbox (PHP 8.3.6, PostgreSQL 16, `vendor/` dari `composer.lock`), bukan di komputer Orang 1.
- Test baru: 23 passed (231 assertions). Test sekolah yang sudah ada: 198 passed bersama test baru.
- Uji mutasi: test gagal pada lima kesalahan yang sengaja dibuat (kolom keluar dari `$fillable`, `required_without` menggantikan `array_key_exists`, service membaca `$data['name']` langsung, `premium_until` ikut di resource, POST menulis audit).
- Migration up, down, lalu up lagi: kolom ada, hilang, ada lagi.
- Suite penuh: kode asli (tanpa perubahan ini) 8 gagal, 687 lulus; dengan perubahan ini 8 gagal yang sama persis, 710 lulus (selisih tepat 23 test baru). Kedelapan yang gagal ada di `Deploy\TrustedProxies*Test` dan `Security\EnforceHttpsTest`, gagal juga pada kode asli di sandbox (kemungkinan karena `.env` sandbox), dan hijau di lokal Orang 1 pada baseline sebelumnya. Belum dijalankan di lokal Orang 1.

## Audit kecamatan/kabupaten
Dikerjakan di bagian audit (cabang `deploy/feat-school-001-audit`, log `FEAT-SCHOOL-001-audit.md`), beserta test-nya.

## Hal yang perlu diketahui
- Pada cabang ini sendiri (bagian non-audit), perubahan kecamatan dan kabupaten belum tercatat di audit; bagian audit menyusul di `deploy/feat-school-001-audit`. Rilis ke production sebaiknya setelah bagian audit ikut di-merge.
- Pesan diselaraskan dengan cakupan endpoint (review silang F-4): pesan sukses PATCH kini "Data sekolah berhasil diubah" dan pesan 403 service "Hanya Super Admin yang boleh mengubah data sekolah". Sudah di-grep: tidak ada test atau dokumen yang mengunci teks lama. Pesan `protected_field` dan pesan pembuatan sekolah tidak diubah.
- Dokumen yang tidak diubah di task ini: `docs/authorization-matrix.md` dan API Contract (penggabungan v1.4).

## Review silang (Orang 2, 4 Des 2026): OK, tanpa temuan yang menahan kode
Laporan lengkap: `FEAT-SCHOOL-001-review-silang.md` (Orang 2). Dibaca dari diff cabang `deploy/feat-school-001` commit 54e1637.

| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Hanya berkas task ini yang berubah (`git diff --stat`) | **OK.** Sembilan berkas: `CreateSchoolRequest`, `UpdateSchoolRequest`, `SchoolResource`, `School`, `SchoolService`, migration baru, `docs/addendum/FEAT-SCHOOL-001.md`, team log, `SchoolKecamatanKabupatenTest`. Tidak ada berkas di luar cakupan task. |
| 2 | `php artisan test` penuh hijau | **OK.** Lokal Orang 1: 718 passed (4555 assertions), 0 gagal. Hasil Pemilik (folder deploy tanpa `.env`, variabel sesi diisi manual; label warning karena itu, bukan kegagalan test): 713 warnings, 5 passed (4555 assertions), 0 gagal (718 test). Hasil di team log sebelumnya (sandbox, 710 lulus dan 8 gagal) sudah digantikan hasil lokal. |
| 3 | "Minimal salah satu" memakai `array_key_exists`, bukan `required_without` | **OK.** `UpdateSchoolRequest::withValidator()` memeriksa `array_key_exists` pada `$this->all()` untuk ketiga field; tidak ada `required_without`. `name` menjadi `sometimes|required`, jadi `name: null` atau `""` tetap 422. |
| 4 | `premium_until` tidak ada di `$fillable`, `$allowed`, resource, maupun migration | **OK.** Hanya muncul di komentar yang melarangnya. `$fillable` menambah tepat `kecamatan` dan `kabupaten`; `$allowed` menjadi `['name','kecamatan','kabupaten']`. |
| 5 | Tidak ada perubahan `AuditLogService`, `AuditLog`, atau `audit_logs` | **OK.** Pada cabang non-audit tidak ada satu pun berkasnya di diff. Audit kecamatan dan kabupaten dikerjakan di cabang `deploy/feat-school-001-audit`. |

Tindak lanjut catatan reviewer: F-1 (klarifikasi 718) dijawab di STATUS EKSEKUSI; F-2 (rujukan errata) diganti nama berkas; F-3 (awalan migration sama dengan AUDIT-001) dicatat di runbook rilis (addendum bagian 4); F-4 (pesan) diubah; F-5 (galat "minimal salah satu" menempel pada field `name`) diterima, FE-SCH-001 hanya mengirim field yang berubah.
