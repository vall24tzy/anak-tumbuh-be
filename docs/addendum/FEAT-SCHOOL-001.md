# FEAT-SCHOOL-001 — Addendum implementasi (bagian non-audit): kecamatan dan kabupaten sekolah

Status: implementasi Orang 1, 2 Des 2026. Dasar: SoT-Amendment-FEAT DF-06 dan bagian 7; Authorization Matrix v5.4 DRAF #65 dan #71; addendum FEAT-QR-Cards-School bagian 2 dan 3; errata DB FEAT bagian 1. Sifat: additive. Bagian audit (`school_kecamatan_update`, `school_kabupaten_update`) **tertunda** sampai FEAT-AUDIT-001 selesai.

## 1. Skema

Migration `2026_12_02_100000_add_kecamatan_kabupaten_to_schools_table`: `schools.kecamatan` dan `schools.kabupaten`, masing-masing `varchar(100)` nullable, tanpa bawaan, tanpa indeks. `down()` menghapus keduanya. Sekolah yang sudah ada bernilai NULL. `premium_until` (FEAT-PREM-001) dan perubahan `audit_logs` (FEAT-AUDIT-001) bukan bagian migration ini.

`School::$fillable` ditambah `kecamatan` dan `kabupaten` (keputusan FINAL per errata 9f9334, bagian 1): `SchoolService::store()` memakai `School::create($data)`, jadi tanpa penambahan ini nilainya dibuang diam-diam. `premium_until` tidak boleh masuk `$fillable`.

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
- Respons PATCH tidak memuat `premium_until`; urutan akhir yang ditetapkan addendum adalah `kecamatan`, `kabupaten`, `premium_until` (yang terakhir ditambahkan FEAT-PREM-001).

## 3. Yang belum dikerjakan (menunggu FEAT-AUDIT-001)

Sampai FEAT-AUDIT-001 selesai, perubahan `kecamatan` atau `kabupaten` lewat PATCH **tidak menulis baris audit**. Task audit harus menambahkan: baris `school_kecamatan_update` dan `school_kabupaten_update` hanya saat nilai berubah, satu baris per field yang berubah, dengan `entity_type = 'school'` dan `entity_id` = id sekolah; `school_name_update` tetap tanpa `entity_*`. Titik perubahannya satu: `SchoolService::update()` (komentar `TERTUNDA` di docblock).

## 4. Rilis

Migration dijalankan lewat koneksi langsung (`DB_DIRECT_URL`) sebelum deploy kode. Kolom nullable, sehingga kode lama tetap berjalan selama jeda. Jalan mundur: kode lama mengabaikan kolom baru.
