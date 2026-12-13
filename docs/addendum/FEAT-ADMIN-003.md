# FEAT-ADMIN-003: wali_kelas, student_count, qr_pending_count pada GET /schools/{school_id}/rombels

**Tanggal:** 10 Des 2026 · **Dasar:** `SoT-Amendment-FEAT-ADMIN-DS01-DS08.md` (DS-06, bagian 2.3), Matrix v5.4 DRAF #74. **Cabang:** `deploy/feat-admin-003` dari `feat/prem-001` (b4ac975), karena route ini baru ada di PREM-001. Hanya baca; Matrix #16 (Master Rombel View: Super Admin DENY) tidak berubah.

## 1. Perubahan
Setiap item `data[]` pada `GET /api/v1/schools/{school_id}/rombels` (Super Admin) mendapat tiga field di AKHIR objek, setelah lima field lama (`id`, `name`, `grade_level`, `academic_year_id`, `premium_until`) yang tidak berubah:

| Field | Tipe | Definisi |
|---|---|---|
| `wali_kelas` | array `{id, name}` | Guru dengan assignment `is_active` di rombel itu, urut nama lalu `id`; `[]` bila belum ada. `id` = `teachers.id` (sama dengan `wali_kelas` di dashboard Student) |
| `student_count` | integer | Semua siswa dengan assignment `active` di rombel itu, apa pun status siswa (active, inactive, graduated) |
| `qr_pending_count` | integer | Bagian dari `student_count`: siswa `students.status = active` yang belum pernah punya QR (`qr_tokens.regenerated_at` null; tanpa baris `qr_tokens` juga dihitung). Kelayakan sama dengan `POST /rombels/{id}/qr-cards` |

Berlaku untuk tahun ajaran bawaan (aktif) maupun `?academic_year_id=`, dan per halaman paginasi. Scope, urutan (`grade_level`, `name`, `id`), paginasi, dan hak akses tidak berubah.

## 2. Kode
`PremiumService::rombelsOfSchool()`: setelah paginasi, dua query agregat untuk seluruh halaman (hitungan siswa digabung dengan QR lewat `LEFT JOIN`; guru terpisah), jadi jumlah query tidak bergantung pada jumlah rombel. `RombelPremiumResource`: tiga field di akhir. Tanpa migration, route, middleware, audit, atau dependensi baru.

## 3. Test
`SchoolRombelCountsTest` (6 test): bentuk dan urutan field; definisi `student_count` dan `qr_pending_count` (tanpa baris QR, sudah punya QR, inactive, graduated, assignment berakhir); `wali_kelas` hanya guru dengan assignment aktif; jumlah query tetap saat rombel bertambah; paginasi dan `academic_year_id`; hanya baca (QR tidak berubah, tanpa audit) dan Headmaster, Teacher, Student tetap 403. Kesamaan `qr_pending_count` dengan jumlah kartu `qr-cards` dibuktikan lewat merge percobaan sementara dengan `deploy/feat-qr-001` (tidak di-commit; lihat team log).

Satu asersi lama diubah: `PremiumEndpointsTest::daftar_rombel_bawaan_tahun_aktif_urutan_dan_bentuk_item` mengunci item tepat lima kunci; kini lima kunci lama dengan urutan sama, ditambah tiga kunci baru.

## 4. Catatan untuk ditinjau (tidak diubah)
1. DS-06 menyebut "tiga field lama"; item sebenarnya punya **lima** field lama. Semuanya dipertahankan.
2. Urutan beberapa wali kelas tidak teruji: indeks unik F-18 hanya mengizinkan satu guru aktif per rombel dan tahun, jadi `wali_kelas` praktis berisi satu elemen. Urutan tetap diterapkan di query.
3. Definisi `student_count` (tanpa membedakan status siswa) adalah keputusan pemilik 11 Des 2026; DS hanya menulis "assignment aktif".

## Pembaruan 13 Des 2026 (opsi C: tahun ajaran aktif pada `qr_pending_count`)

Teks di atas tidak diedit (riwayat). Keputusan Pemilik 13 Des 2026: syarat Academic Year aktif ditegakkan pada kartu QR sekelas dan pada `qr_pending_count` (rincian dan alasan di addendum `FEAT-ADMIN-001.md`, bagian "Pembaruan 13 Des 2026", B).

- **Definisi baru `qr_pending_count`:** siswa `status = active` dan belum pernah punya QR (`qr_tokens.regenerated_at` null atau tanpa baris `qr_tokens`) dan assignment `active`-nya berada pada Academic Year yang `is_active` di sekolahnya. Rombel tahun ajaran lama (`?academic_year_id=` tahun lama) menghasilkan `qr_pending_count` 0.
- **Tidak berubah:** `student_count` (semua assignment `active` di rombel itu, DS-06), `wali_kelas`, lima field lama, urutan field, jumlah query. `qr_pending_count` tetap bagian dari `student_count`; pada tahun lama bisa 0 sementara `student_count` > 0.
- **Kode:** `PremiumService::rombelsOfSchool()`: agregat menambah `LEFT JOIN academic_years` (aktif, sekolah sama) dan syarat `ay.id IS NOT NULL` pada hitungan `qr_pending_count` saja. Tanpa migration, tanpa kode galat, tanpa perubahan bentuk respons.
- **Test:** `SchoolRombelCountsTest` (7 test): asersi rombel tahun lama diubah (`qr_pending_count` 0, `student_count` 1); tambahan test siswa dengan assignment aktif di dua tahun ajaran.
- **Paritas dengan `POST /rombels/{id}/qr-cards`:** definisi kini sama dengan syarat kartu di `QrCardService` (ADMIN-001). `QrCardService` tidak ada di cabang ini (basis `feat/prem-001`), jadi test lintas endpoint belum bisa ditulis di sini; buktinya setelah kedua cabang digabung (FEAT-TEST-001, K2).
