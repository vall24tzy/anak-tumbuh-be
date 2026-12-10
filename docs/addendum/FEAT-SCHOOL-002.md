# FEAT-SCHOOL-002 — Addendum implementasi: kecamatan dan kabupaten pada `school` di `GET /auth/me` (Headmaster dan Teacher)

Status: implementasi Orang 1, 8 Des 2026. Dasar: `API-Contract-v1.3-Addendum-FEAT-Auth-Me-School.md` (DRAF Peninjau, keputusan Pemilik pilihan A1), SoT-Amendment-FEAT DF-06 dan bagian 7, FEAT-SCHOOL-001 (kolom `schools.kecamatan` dan `schools.kabupaten`). Sifat: **additive**, tanpa skema, tanpa route, tanpa audit, tanpa middleware. Dikerjakan atas persetujuan Pemilik walau dasar dokumennya belum lengkap (lihat bagian 4).

## 1. Perubahan perilaku

`GET /api/v1/auth/me`:

| Role | `school` sebelum | `school` sesudah |
|---|---|---|
| Headmaster, Teacher | `{id, name}` atau `null` | `{id, name, kecamatan, kabupaten}` atau `null` |
| Student | `{id, name}` atau `null` | tidak berubah |
| Super Admin | tidak ada `school` | tidak berubah |

- Tepat empat kunci, berurutan: `id`, `name`, `kecamatan`, `kabupaten`. `premium_until` sekolah, `address`, `logo`, dan field sekolah lain tidak ikut.
- `kecamatan` dan `kabupaten`: string atau `null`. Sekolah lama yang belum diisi: kunci tetap ada, bernilai `null`.
- Bila profil tidak punya sekolah, `school` tetap `null`.
- Dibaca dari database pada setiap permintaan (bukan dari token): setelah `PATCH /schools/{id}`, `GET /auth/me` berikutnya dengan token yang sama langsung memperlihatkan nilai baru.
- Kunci tingkat atas staf (`id, role, name, nip, school`) tidak berubah (F-25).

## 2. Kode

Satu berkas kode: `app/Http/Resources/User/MeResource.php`.

- `staffProfile()` kini memanggil metode baru `staffSchoolData()` (empat kunci).
- `schoolData()` **tidak diubah** dan tetap dipakai blok Student. Mengubahnya untuk semua role akan membocorkan `kecamatan` dan `kabupaten` ke Student (dibuktikan oleh uji mutasi, bagian 3).
- Tidak ada query baru: relasi `school` dibaca secara lazy satu kali per permintaan seperti sebelumnya. Diukur: `GET /auth/me` Headmaster 4 query sebelum dan 4 query sesudah perubahan, dengan `schools` dibaca satu kali.

Test baru: `tests/Feature/Auth/MeStaffSchoolRegionTest.php` (7 test). File baru dipilih agar tidak mengubah `AuthMeTest` dan `MeStudentRombelPhotoTest` (yang juga diubah FEAT-PREM-001, sehingga menghindari konflik merge). Asersi lama tidak diubah.

## 3. Test (acuan butir 1 sampai 8 addendum Peninjau bagian 4)

| Butir | Test | Catatan |
|---|---|---|
| 1 | `headmaster_dan_teacher_school_memuat_tepat_empat_kunci_berurutan_dengan_nilai` | urutan kunci dan nilai; kunci tingkat atas tetap |
| 2 | `sekolah_lama_belum_diisi_kunci_wilayah_ada_bernilai_null` | |
| 3 | `student_school_tetap_hanya_id_dan_name` | kunci wilayah tidak ada |
| 4 | `super_admin_tanpa_school_dan_staf_tanpa_profil_school_null` | cabang `null` untuk staf tanpa profil **hanya bisa diuji langsung pada resource**: lewat HTTP staf tanpa profil aktif ditolak 403 oleh gerbang `jwt` (F-14) |
| 5 | `nilai_baru_terlihat_setelah_patch_sekolah_dengan_token_yang_sama` | termasuk menghapus nilai (`null`) |
| 6 | `premium_until_address_dan_field_sekolah_lain_tidak_muncul` | bila kolom `premium_until` ada (setelah PREM-001 ter-merge), test mengisinya lebih dulu agar bermakna |
| 7 | `jumlah_query_auth_me_staf_tidak_bertambah_dan_schools_dibaca_sekali` | invarian terhadap sekolah terisi/kosong dan `schools` dibaca tepat sekali; nilai absolut sebelum dan sesudah diukur terpisah (4 dan 4) |
| 8 | seluruh test `Auth` yang ada | 141 passed bersama `SchoolUpdateTest`; tidak ada asersi lama yang diubah |

Uji mutasi (sandbox): (a) pada kode lama 4 dari 7 test baru gagal (3 lainnya memang berlaku untuk perilaku yang tidak berubah); (b) bila `schoolData()` diubah untuk semua role, test Student gagal.

## 4. Catatan dasar dokumen (gap yang diketahui)

Status pada 8 Des 2026 (saat kode ditulis) dan pembaruan 10 Des 2026 (semua gap sudah ditutup di dokumen, tetapi seluruhnya masih DRAF):

- Task belum ada di Task Board Fitur v1.9 (addendum Peninjau menyebutnya masuk v2.0). **Pembaruan 10 Des:** FEAT-SCHOOL-002 ada di Task Board Fitur v2.0 (DRAF).
- Authorization Matrix v5.4 DRAF_2 belum memuat baris "School Kecamatan/Kabupaten, View via GET /auth/me". #71 hanya mengatur pengubahan oleh Super Admin. **Pembaruan 10 Des:** Matrix v5.4 DRAF_2 kini memuat baris #83 (View School Kecamatan & Kabupaten via GET /auth/me; Headmaster dan Teacher ALLOW, Student DENY; status DRAF).
- Penegasan A1 belum tertulis di SoT-Amendment-FEAT (bagian 7 hanya mengatur isi kartu). **Pembaruan 10 Des:** A1 menjadi bagian 10 SoT-Amendment-FEAT-DF01-DF22.md di `feat/doc-003` (9148d4c); dilaporkan, tanda tangan tertulis menyusul.
- Addendum Peninjau berstatus DRAF dan belum ada di repositori. **Pembaruan 10 Des:** DRAF v2 sudah di cabang ini (75143e7) pada `docs/addendum/API-Contract-v1.3-Addendum-FEAT-Auth-Me-School.md`; masih DRAF.

Kode ditulis sesuai addendum DRAF atas persetujuan Pemilik; bila dokumen akhir berbeda, hanya `staffSchoolData()` yang perlu disesuaikan. Redaksi DRAF v2 bagian 3 ("dibaca lazy") sudah mengikuti koreksi Orang 1; kode tidak berubah.

## 5. Catatan merge (hasil merge percobaan, sandbox, bukan lokal Orang 1)

Dasar cabang: `deploy/feat-school-001-audit`. Merge percobaan ke dalam cabang ini (tanpa mengubah cabang aslinya):

| Percobaan | Hasil |
|---|---|
| + `origin/feat/prem-001` (b4ac975) | `MeResource.php` dan `MeStudentRombelPhotoTest.php` **auto-merge tanpa konflik**. Konflik hanya di `SchoolResource.php` (SCHOOL-001 lawan PREM-001, sudah diketahui, bukan dari task ini). |
| + `origin/feat/prem-002` (d3d8d50) di atas hasil sebelumnya | Tanpa konflik tambahan. |

Dalam percobaan itu (konflik `SchoolResource` diselesaikan manual ke urutan kecamatan, kabupaten, premium_until), suite penuh: 806 passed, 1 skipped, 11 gagal. Delapan gagal = lingkungan sandbox (`Deploy\TrustedProxies*Test`, `Security\EnforceHttpsTest`). Tiga lainnya **bukan dari task ini** (gagal juga pada merge SCHOOL-001-audit + PREM-001 tanpa commit SCHOOL-002):
1. `SchoolKecamatanKabupatenTest::urutan_field_resource_berakhir_dengan_kecamatan_lalu_kabupaten_tanpa_premium_until`
2. `SchoolKecamatanKabupatenTest::kolom_kecamatan_dan_kabupaten_varchar_100_nullable_dan_tanpa_premium_until`
3. **`PremiumEndpointsTest::premium_until_bukan_fillable_dan_tidak_masuk_allowlist`**: test PREM-001 melarang kata `premium_until` di `UpdateSchoolRequest.php`, sedangkan komentar di berkas itu (dari SCHOOL-001, baris 15) memuat kata tersebut. Butir 3 belum tercatat di ringkasan merge sebelumnya; patch MERGE-FIX yang ada untuk dua test pertama tidak menanganinya. Perlu keputusan Orang 2: ubah redaksi komentar di `UpdateSchoolRequest.php` atau sesuaikan test.

Urutan merge: setelah FEAT-AUDIT-001 dan FEAT-SCHOOL-001 (cabang ini bertumpu pada `deploy/feat-school-001-audit`), sebelum atau sesudah PREM-001 tidak berpengaruh pada task ini.

## 6. Dampak ke dokumen lain

- API Contract v1.4 (saat rilis): ubah baris shape `GET /auth/me` pada F-25 dan INTEG-ME-001 agar `school` Headmaster/Teacher memuat empat kunci.
- Matrix: baris baru View via `GET /auth/me` kini #83 (DRAF, ditulis Peninjau/Orang 2). Tidak diubah di task ini.
- Panduan Alur Kerja (FEAT-DOC-002): bagian 5.7 (`/auth/me`).
- FE: FE-QR-001 dan FE-QR-002 membaca `kecamatan` dan `kabupaten` kartu satuan dari `GET /auth/me`; sebaiknya memanggil ulang sebelum membuat kartu.
