# FEAT-SCHOOL-001 — Addendum implementasi: kecamatan dan kabupaten sekolah (bagian non-audit dan bagian audit)

Status: implementasi Orang 1, 2 Des 2026. Dasar: SoT-Amendment-FEAT DF-06 dan bagian 7; Authorization Matrix v5.4 DRAF #65 dan #71; addendum FEAT-QR-Cards-School bagian 2 dan 3; errata DB FEAT bagian 1. Sifat: additive. Bagian audit (`school_kecamatan_update`, `school_kabupaten_update`) dikerjakan terpisah di cabang `deploy/feat-school-001-audit` setelah FEAT-AUDIT-001 (lihat bagian 3).

## 1. Skema

Migration `2026_12_02_100000_add_kecamatan_kabupaten_to_schools_table`: `schools.kecamatan` dan `schools.kabupaten`, masing-masing `varchar(100)` nullable, tanpa bawaan, tanpa indeks. `down()` menghapus keduanya. Sekolah yang sudah ada bernilai NULL. `premium_until` (FEAT-PREM-001) dan perubahan `audit_logs` (FEAT-AUDIT-001) bukan bagian migration ini.

`School::$fillable` ditambah `kecamatan` dan `kabupaten` (keputusan FINAL per `DB-Design-v1.5-Errata-FEAT.md` bagian 1): `SchoolService::store()` memakai `School::create($data)`, jadi tanpa penambahan ini nilainya dibuang diam-diam. `premium_until` tidak boleh masuk `$fillable`.

## 2. Perilaku endpoint

| Endpoint | Perubahan |
|---|---|
| `POST /schools` | Body menerima `kecamatan` dan `kabupaten` (opsional, `nullable|string|max:100`). Tersimpan. Tidak menulis audit (seperti sebelumnya). |
| `PATCH /schools/{id}` | Field yang diizinkan: `name`, `kecamatan`, `kabupaten`. Minimal salah satu wajib ada (422 `validation_failed` bila ketiganya hilang). Hanya field yang dikirim yang berubah. Field lain tetap 422 `protected_field`. |
| `GET /schools`, `GET /schools/{id}` | `SchoolResource` memuat `kecamatan` lalu `kabupaten` di akhir objek (juga pada respons POST dan PATCH). |

Aturan PATCH:
- `name` menjadi `sometimes|required`: boleh tidak dikirim, tetapi bila dikirim `null` atau `""` tetap 422 (nama tidak bisa dikosongkan).
- `{ "kecamatan": null }`, `{ "kabupaten": null }`, dan `""` (diubah middleware menjadi null) menghapus nilai dan berhasil 200.
- "Minimal salah satu" memakai `array_key_exists` pada input lewat `withValidator`, **bukan** `required_without`, karena validator Laravel menganggap `null` sebagai "tidak ada" sehingga request hapus-nilai akan ditolak.
- Nilai sama dengan nilai tersimpan: 200 tanpa penulisan. Audit `school_name_update` tetap hanya ditulis bila `name` benar-benar berubah.
- Pesan: sukses PATCH "Data sekolah berhasil diubah"; 403 service "Hanya Super Admin yang boleh mengubah data sekolah" (hanya teks, kontrak tidak berubah; tidak ada test atau dokumen yang mengunci teks lama).
- Respons PATCH tidak memuat `premium_until`; urutan akhir yang ditetapkan addendum adalah `kecamatan`, `kabupaten`, `premium_until` (yang terakhir ditambahkan FEAT-PREM-001).

## 3. Audit kecamatan dan kabupaten (bagian audit; bergantung pada FEAT-AUDIT-001)

`SchoolService::update()` kini menulis audit untuk dua field wilayah, memakai `AuditLogService::record()` dengan parameter entity dari FEAT-AUDIT-001:

| Perubahan | `action` | `target_user_id` | `entity_type` | `entity_id` |
|---|---|---|---|---|
| `kecamatan` berubah | `school_kecamatan_update` | `null` | `school` (`AuditLog::ENTITY_SCHOOL`) | `schools.id` |
| `kabupaten` berubah | `school_kabupaten_update` | `null` | `school` | `schools.id` |
| `name` berubah | `school_name_update` | `null` | `null` (aksi lama tidak diubah) | `null` |

Aturan:
- Satu baris per field yang berubah (tiga field berubah sekaligus = tiga baris).
- Hanya bila nilai BENAR-BENAR berubah (D-14), setelah normalisasi (trim; `""` menjadi `null`): nilai sama, `null` ke `null`, dan `""` ke `null` pada kolom yang sudah kosong tidak menulis baris. Menghapus nilai (nilai ke `null`) dan mengisi nilai (`null` ke nilai) dihitung berubah.
- Ditulis SETELAH transaksi simpan commit, di luar closure `DB::transaction` (audit yang gagal di dalam transaksi PostgreSQL membuat transaksi aborted). Flag berubah dihitung sebelum `save()`.
- Request gagal (401, 403, 404, 422) tidak menulis baris audit APA PUN, dan pada 422 nilai wilayah juga tidak tersimpan.
- `POST /schools` tetap tidak menulis audit.
- `AuditLogService`, `AuditLog`, dan skema `audit_logs` tidak diubah di task ini (milik FEAT-AUDIT-001).

## 4. Rilis

Migration dijalankan lewat koneksi langsung (`DB_DIRECT_URL`) sebelum deploy kode. Kolom nullable, sehingga kode lama tetap berjalan selama jeda. Jalan mundur: kode lama mengabaikan kolom baru.

Urutan rilis tambahan untuk bagian audit: migration FEAT-AUDIT-001 (kolom `entity_type`/`entity_id` pada `audit_logs`) harus jalan SEBELUM deploy kode ini. Guard `Schema::hasTable` pada `AuditLogService` tidak mengecek kolom, jadi kode ini pada tabel tanpa kolom itu gagal menulis audit wilayah secara diam-diam (peringatan di log, non-blocking). Production/Preview Supabase: migrasi lewat session pooler 5432 (`DB_DIRECT_URL`).

Catatan runbook (review silang F-3): migration FEAT-SCHOOL-001 (`2026_12_02_100000_add_kecamatan_kabupaten_to_schools_table`) dan migration FEAT-AUDIT-001 (`2026_12_02_100000_add_entity_columns_to_audit_logs_table`) berawalan tanggal sama tetapi namanya berbeda dan tabelnya berbeda; keduanya berjalan menurut urutan nama berkas dan tidak saling bergantung. **Kedua** migration harus jalan SEBELUM deploy kode.
