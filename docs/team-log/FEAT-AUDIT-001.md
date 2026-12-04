# FEAT-AUDIT-001 — Log

**Status:** kode dan test sudah **dijalankan** (4 Des 2026): filter 8 test lulus dan suite penuh 703 test, 0 gagal; review silang Orang 1: **OK** (commit `5a1eba3`, tanpa temuan yang menahan). Merge oleh Pemilik menunggu tanda tangan bagian 5 sampai 7 `SoT-Amendment-FEAT-DF01-DF22.md`; urutan merge yang disepakati: FEAT-AUDIT-001 pertama, lalu FEAT-SCHOOL-001 (lengkap dengan audit), FEAT-QR-001, FEAT-PREM-001.
**PIC:** Orang 2 · **Reviewer:** Orang 1 · **Dasar:** `SoT-Amendment-FEAT-DF01-DF22.md` bagian 6 (K-3), `DB-Design-v1.5-Errata-FEAT.md` bagian 4, F-31, D-14, D-16

## Ringkasan

- `audit_logs` mendapat dua kolom nullable: `entity_type varchar(30)` (`student`, `rombel`, `school`) dan `entity_id bigint`, dengan indeks `(entity_type, entity_id)`. Tanpa foreign key (referensi polimorfik, tabel append-only). Baris lama NULL, tanpa backfill.
- `AuditLogService::record()` mendapat dua parameter opsional di AKHIR: `?string $entityType = null`, `?int $entityId = null`. Ketujuh pemanggil lama (2 sampai 3 argumen posisi) tidak berubah dan tidak mengisi kolom baru.
- `AuditLog::$fillable` ditambah kedua kolom (tanpa ini `create()` mengabaikannya diam-diam). Konstanta `AuditLog::ENTITY_STUDENT|ROMBEL|SCHOOL` disediakan untuk pemanggil FEAT.
- Sifat lama tetap: tidak pernah melempar ke pemanggil; dilewati bila tabel tidak ada.
- Tidak ada perubahan endpoint, route, resource, atau aturan bisnis. Aksi lama (`school_name_update`, `teacher_update`, `qr_regenerate`, dll.) sengaja tidak diubah (FEAT-DOC-001 6a(e)). Nilai lama/baru tidak dicatat.

## File

- `database/migrations/2026_12_02_100000_add_entity_columns_to_audit_logs_table.php` (baru; pola F-31: dilewati bila tabel tidak ada; idempoten; `down()` = `dropIndex` + `dropColumn`)
- `app/Models/AuditLog.php`, `app/Services/User/AuditLogService.php`
- `tests/Feature/Audit/AuditLogEntityColumnsTest.php` (baru, 8 test): skema (tipe, panjang, nullable), indeks, `$fillable`, pemanggil lama NULL, simpan entity tanpa target, simpan target + entity, tidak melempar saat INSERT gagal, `down()`/`up()`/`up()` ulang.
- `docs/team-log/FEAT-AUDIT-001.md`

## Hasil uji

Lingkungan hasil Pemilik: PHP 8.3.30 (ZTS, Windows); PostgreSQL uji lokal port 5434; database uji khusus `anak_tumbuh_feat_audit` (bukan Supabase); tanpa `.env` (label "warning" pada tiap test berasal dari PHP yang mencoba membuka `.env` yang memang tidak ada; yang menentukan adalah 0 failed).

1. `php artisan test --filter=AuditLogEntityColumnsTest`: **8 test lulus** (`8 warnings (23 assertions)`). Putaran pertama gagal semua (0 assertion) karena koneksi default Laravel tanpa `.env` adalah sqlite (`DB_CONNECTION` belum diatur ke `pgsql`); itu masalah sesi uji, bukan kode, dan hilang setelah `DB_CONNECTION=pgsql` diatur.
2. `php artisan test` penuh: **703 test, 0 gagal** (`698 warnings, 5 passed (4347 assertions)`, 155,5 detik). Angka ini = dasar 695 + 8 test baru; assertion 4324 + 23.
3. Hasil Orang 1 (mesin dan lingkungan sendiri): 703 passed, 4347 assertions.
4. Test lama yang ditandai khusus ikut lulus: `AuditLogNullableTargetTest`, test password reset, QR, sekolah, guru, dan `FrameworkAdvisoryGuardTest`.

Catatan test: `record_tidak_melempar_bila_penulisan_gagal` sengaja tidak menjalankan query sesudah INSERT yang gagal, karena di dalam transaksi PostgreSQL (`RefreshDatabase`) transaksi menjadi aborted. Ini bukti perilaku yang sama yang menjadi alasan audit kartu QR sekelas ditulis setelah commit.

## Catatan rilis (masuk FEAT-RELEASE-001)

- Migration **wajib jalan sebelum** deploy kode yang memakai kolom ini. Guard `Schema::hasTable` tidak mengecek kolom; kode baru pada tabel tanpa kolom gagal menulis diam-diam (peringatan di log) dan jejak audit hilang.
- Production/Preview Supabase: migrasi lewat session pooler 5432 (`DB_DIRECT_URL`), bukan transaction pooler 6543.
- Tidak ada variabel env baru dan tidak ada dependensi composer baru. Kode lama mengabaikan kolom baru, sehingga jeda antara migrasi dan deploy aman.
- Jalan mundur: kode lama berjalan tanpa kolom ini; `down()` membuang kedua kolom beserta identitas yang sudah tercatat.

## Untuk reviewer

1. Pemanggil lama: tidak ada yang memakai argumen bernama atau lebih dari tiga posisi; tidak ada mock `AuditLogService` di test.
2. Pastikan kedua kolom ada di `$fillable` dan test `record_dengan_entity_*` membuktikan nilainya tersimpan.
3. `down()` membuang data identitas; wajar karena kolomnya khusus FEAT.
