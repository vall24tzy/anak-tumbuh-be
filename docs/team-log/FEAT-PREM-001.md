# FEAT-PREM-001 — Log

**Status:** kode dan test sudah **dijalankan** (4 Des 2026; hasil di bagian "Hasil uji") dan **review silang Orang 1 sudah masuk: OK, tanpa temuan yang menahan kode** (754 passed di mesinnya, commit `d6e8296`; sembilan keputusan teknis disetujui semua). **Jangan di-merge** sebelum urutan merge yang disepakati (FEAT-AUDIT-001, FEAT-SCHOOL-001, FEAT-QR-001, baru FEAT-PREM-001) dan tanda tangan SoT-Amendment-FEAT bagian 5 sampai 7.
**PIC:** Orang 2 · **Reviewer:** Orang 1 · **Cabang:** `feat/prem-001` (dari `feat/audit-001`, karena audit premium memakai `entity_type`/`entity_id`) · **Dasar:** `SoT-Amendment-FEAT-DF01-DF22.md` (DF-08, DF-09, DF-14, K-1 s/d K-4), `API-Contract-v1.3-Addendum-FEAT-Premium.md` bagian 1, 2, 3, 5, 6, `DB-Design-v1.5-Errata-FEAT.md` bagian 1, 2, 3, 5, Matrix v5.4 #72, #74

## Ringkasan

- **Skema:** `premium_until` (`timestamp`, nullable, tanpa bawaan, tanpa indeks) pada `students`, `rombels`, `schools`. Satu migration, idempoten, `down()` membuang kolom. Bukan `$fillable` pada ketiga model.
- **`PremiumResolver`** (`app/Services/Premium/`): SATU-SATUNYA aturan premium. Siswa premium bila salah satu dari tiga tingkat aktif (`> T` strict, T = waktu UTC dari aplikasi, bukan `now()` database); efektif = terbesar di antara yang aktif; NULL dan nilai kedaluwarsa tidak menentukan hasil. Assignment diambil dari Academic Year aktif **sekolah siswa** (join `academic_years.is_active` + `student_class_assignments.status = 'active'`; dijamin paling banyak satu baris oleh dua indeks unik parsial). Daftar memakai SATU query untuk banyak siswa (`statusForStudents()`/`attach()`), bukan per baris.
- **Endpoint (hanya Super Admin; `role:super_admin` + guard ganda di service):** `PATCH /students/{id}/premium`, `PATCH /rombels/{id}/premium`, `PATCH /schools/{id}/premium`, `POST /students/premium/bulk` (atomik, 1..200 id unik, `student_ids.N` + `not_found`), `GET /schools/{school_id}/rombels` (baca saja, bawaan tahun aktif, urutan `grade_level, name, id`). Matrix #16 tidak berubah (`GET /rombels` tetap 403 untuk Super Admin).
- **Audit:** `student_premium_update` (target = `users.id` siswa), `rombel_premium_update`, `school_premium_update` (target null), semua dengan `entity_type` + `entity_id`. Hanya bila nilai berubah (instan UTC identik = sama), ditulis SETELAH commit. Bulk: satu baris per siswa yang berubah.
- **Field respons (selalu di akhir):** `GET /auth/me` dan `GET /dashboard/student` (Student): `is_premium`, `premium_until`; `GET /students` dan `GET /students/{id}`: `is_premium`, `premium_until` (setelah `qr_regenerated_at` untuk Teacher); `GET /students/{id}` hanya Super Admin: `premium_sources` (mentah per tingkat, termasuk yang lewat); `GET/PATCH /schools`: `premium_until` mentah.
- **Bagian 3.6:** `premium_until` tidak ada di `$fillable` maupun allowlist; PATCH siswa dan sekolah menolaknya 422 `protected_field`; POST/PATCH lain mengabaikannya (dikunci test).
- **Tidak termasuk (FEAT-PREM-002):** penguncian `gamification/me`, `rankings/*`, penyamaran `poin`/level, penyaringan ranking. `poin` pada respons tidak disentuh.

## File

Baru: `database/migrations/2026_12_04_100000_add_premium_until_to_students_rombels_schools.php`, `app/Services/Premium/{PremiumResolver,PremiumStatus,PremiumService}.php`, `app/Http/Controllers/V1/Premium/PremiumController.php`, `app/Http/Requests/Premium/{ParsesPremiumUntil,SetPremiumRequest,BulkPremiumRequest,SchoolRombelListRequest}.php`, `app/Http/Resources/Premium/RombelPremiumResource.php`, `routes/v1/premium.php`, `tests/Concerns/PremiumTestHelpers.php`, `tests/Feature/Premium/{PremiumResolverTest,PremiumEndpointsTest,PremiumFieldsTest,PremiumMigrationTest}.php` (51 test), `docs/team-log/FEAT-PREM-001.md`.
Diubah (tes lama, hanya ekspektasi key respons): `tests/Feature/Auth/MeStudentRombelPhotoTest.php`, `tests/Feature/Dashboard/DashboardStudentTest.php`.
Diubah: `routes/api.php`, `StudentResource`, `StudentListResource`, `StudentController` (`show`), `StudentService` (`index`, `showWithPremium`, konstruktor), `MeResource`, `DashboardService` (konstruktor, `forStudent`), `SchoolResource`.

## Keputusan teknis yang saya ambil (mohon dikonfirmasi reviewer)

1. **`""` ditolak 422, bukan dianggap null.** Middleware `ConvertEmptyStringsToNull` mengubah `""` menjadi `null` sebelum validasi; tanpa pemeriksaan isi mentah, `""` diam-diam mencabut premium. Sesuai "format salah = 422".
2. **Resolusi detik.** Pecahan detik pada input dibuang; perbandingan "sama" dan kolom memakai detik penuh.
3. **Evaluasi aturan di PHP** dari satu query join (bukan `GREATEST` di SQL). Hasilnya sama dengan errata bagian 3. Untuk FEAT-PREM-002 (ranking angkatan perlu filter di SQL) varian SQL ditambah di `PremiumResolver` yang sama beserta test kesetaraan.
4. **Tanpa cast Eloquent** pada `premium_until`: nilai kolom dibaca sebagai string UTC lewat `PremiumResolver::parseUtc()` supaya tafsirnya tidak bergantung `APP_TIMEZONE`. Test yang menulis nilai memakai `DB::table()`/`forceFill`.
5. **`academic_year_id` milik sekolah lain atau tidak ada** pada `GET /schools/{id}/rombels` menghasilkan daftar kosong (200). Addendum diam soal ini.
6. **`whereNumber`** pada route baru: id bukan angka = 404 (bukan 500 `TypeError`).
7. **`updated_at`** baris `students`/`rombels`/`schools` ikut berubah saat premium diubah (update lewat Eloquent builder).
8. **`SchoolResource` juga dipakai `POST /schools`**: respons 201 ikut memuat `premium_until: null` (additif).
9. **`/auth/me` (Student) dan `/dashboard/student`** menambah satu query per request (status dibaca dari database, bukan JWT; sesuai addendum bagian 1).

## Konflik dokumen

**Tidak ada yang terbuka.** Tiga temuan awal sudah tertutup pada dokumen terbaru (dicocokkan 4 Des 2026 dengan berkas yang diunggah Pemilik):

- **AC FEAT-PREM-001 butir (3), "zona Asia/Jakarta" vs UTC:** ditutup di Task Board Fitur v1.8 (riwayat v1.7 -> v1.8, 3 Des 2026): batas tepat waktu memakai waktu acuan UTC dari aplikasi; Asia/Jakarta hanya untuk tampilan di FE. Kode dan test mengikuti UTC.
- **Matrix v5.4 #71 belum memuat kabupaten:** ditutup di `Authorization_Matrix_ANAKTUMBUH_v5_4_DRAF` terbaru: #71 berjudul "Update School Kecamatan & Kabupaten"; #65, Role Summary, Business Rules 29 s/d 31, dan Changelog v5.4 (revisi 2 Des 2026) sudah memuat kabupaten.
- **Urutan field `SchoolResource`:** ditetapkan `kecamatan`, `kabupaten`, lalu `premium_until` (addendum QR/School bagian 2.4 dan addendum Premium bagian 2). Langkah gabungnya ada di bagian "Urutan merge" di bawah.

## Urutan merge (disepakati; tanpa rebase sebelum ada kabar Pemilik)

FEAT-AUDIT-001, lalu FEAT-SCHOOL-001 (lengkap dengan audit), lalu FEAT-QR-001, lalu FEAT-PREM-001. Setelah FEAT-SCHOOL-001 di-merge, `feat/prem-001` di-rebase di atasnya dan urutan field `SchoolResource` disusun `kecamatan`, `kabupaten`, `premium_until`. PREM-001 tidak mengubah `School::$fillable` (`premium_until` tidak boleh masuk `$fillable`).

## Review silang Orang 1

Hasil: **OK, tanpa temuan yang menahan kode**; 754 test lulus di mesin Orang 1 (commit `d6e8296`). **Kesembilan keputusan teknis di atas disetujui semuanya.** Dua kalimat yang diminta Orang 1 sudah ditambahkan Pemilik ke addendum Premium: pecahan detik dibuang (bagian 3), dan `academic_year_id` milik sekolah lain atau tidak ada menghasilkan daftar kosong (bagian 3.5). Catatan penggabungan: test `SchoolResource` milik Orang 1 yang mengasersi ekor field akan gagal saat PREM-001 masuk; Orang 1 yang membuat patch kecilnya saat penggabungan, dan `SchoolResource` tidak diubah lagi di cabang PREM sebelum saat itu.

## Hasil uji

Lingkungan: PHP 8.3.30 (ZTS, Windows); PostgreSQL uji lokal port 5434; database uji khusus `anak_tumbuh_feat_prem` (bukan Supabase); `DB_URL` dan `DB_DIRECT_URL` kosong; tanpa `.env` (label "warning" pada tiap tes berasal dari PHP yang mencoba membuka `.env` yang memang tidak ada; yang menentukan adalah 0 failed).

1. **Filter `Premium`, putaran 1:** 1 failed, 50 warnings (403 assertions). Satu tes gagal (`perubahan berlaku pada request berikutnya dengan token yang sama`, 401): masalah pada tes (memakai ulang token siswa setelah login Super Admin di proses yang sama), bukan pada kode premium. Tes ditulis ulang agar tidak memakai ulang token lintas user.
2. **Filter `Premium`, putaran 2 (setelah perbaikan):** **51 tes, 0 failed** (`51 warnings (409 assertions)`).
3. **Suite penuh, putaran 1 (sebelum perbaikan tes lama):** `4 failed, 745 warnings, 5 passed (4739 assertions)` = 754 tes (703 + 51 sesuai perkiraan), 157,85 detik. Keempat kegagalan adalah tes LAMA yang mengunci daftar key respons secara persis; semuanya karena dua field baru `is_premium` dan `premium_until` di akhir objek, yang justru diwajibkan addendum Premium bagian 2:
   - `MeStudentRombelPhotoTest` > `field lama auth me student tidak berubah dan field baru ditambahkan di akhir`
   - `MeStudentRombelPhotoTest` > `field lama dashboard student tidak berubah dan field baru ditambahkan di akhir`
   - `DashboardStudentTest` > `bentuk response lengkap sesuai contract 25 dengan urutan field`
   - `DashboardStudentTest` > `student tanpa assignment tetap berfungsi dengan wali kelas null dan level tetap ada`

   Perbaikan: ekspektasi `array_keys` keempat tes itu ditambah `is_premium`, `premium_until` di akhir; urutan field lama tidak berubah. Tidak ada tes lama lain yang gagal (termasuk `AuditLogEntityColumnsTest`, `StudentListQrRegeneratedAtTest` [N+1], `AuthMeTest`, `SchoolUpdateTest`, `RankingTest`, `FrameworkAdvisoryGuardTest`).
4. **Suite penuh, putaran 2 (setelah perbaikan tes lama):** Tests:    749 warnings, 5 passed (4756 assertions)

## Catatan rilis (masuk FEAT-RELEASE-001)

- Migration `premium_until` **wajib jalan sebelum** deploy kode ini (kode membaca kolom dengan join). Supabase: session pooler 5432 (`DB_DIRECT_URL`). Migration `entity_*` (FEAT-AUDIT-001) harus lebih dulu.
- Tidak ada variabel env baru dan tidak ada dependensi composer baru. Kode lama mengabaikan kolom baru; jalan mundur: kolom boleh dibiarkan.
- Tidak ada penjadwal: kedaluwarsa dihitung saat dibaca.
- Kinerja: `GET /students` +1 query (join 5 tabel, `WHERE s.id IN (halaman)`). Pengukuran ranking angkatan ada di FEAT-PREM-002.

## Untuk reviewer

1. `PremiumResolver` hanya satu tempat aturan; tidak ada salinan rumus di service lain.
2. Pastikan `premium_until` tidak ada di `$fillable` maupun allowlist (test `premium_until_bukan_fillable_dan_tidak_masuk_allowlist`).
3. Audit ditulis setelah transaksi (`PremiumService`), dan baris audit tidak muncul untuk request gagal atau nilai sama.
4. Urutan key respons: field premium paling akhir; pada list Teacher sesudah `qr_regenerated_at`.
