# API Contract v1.3: Addendum FEAT: kecamatan dan kabupaten pada `school` di `GET /auth/me`

Status: **DRAF v2** (Peninjau), 9 Des 2026; keputusan A1 ditegaskan pada SoT-Amendment FEAT bagian 10 (DRAF); API Contract v1.3 (F-25 final) tidak ditulis ulang, perubahan dicatat untuk v1.4; koreksi redaksi bagian 3 setelah review FEAT-SCHOOL-002. Ditempatkan di cabang SCHOOL-002 (K6) pada jalur `docs/addendum/API-Contract-v1.3-Addendum-FEAT-Auth-Me-School.md`, jalur yang sudah dirujuk addendum implementasi Orang 1 (`docs/addendum/FEAT-SCHOOL-002.md`). Keduanya saling melengkapi: berkas ini kontraknya, berkas Orang 1 catatan implementasinya. Sumber keputusan: Pemilik, pilihan **A1** (percakapan Peninjau, sesudah `SoT-Amendment-FEAT-DF01-DF22.md` bagian 7). Menutup celah antar-SoT: DF-06 mewajibkan nama kecamatan dan kabupaten pada kartu QR, DF-04 mengarahkan kartu satuan lewat `POST /qr-tokens/{student_id}/regenerate` yang hanya mengembalikan `qr_payload`, sedangkan Teacher tidak punya jalur baca data itu (`GET /schools` dan `GET /schools/{id}` khusus Super Admin; `GET /auth/me` hanya memuat `school: {id, name}`).

Sifat: **additive**. Mengubah hanya isi objek `school` pada `GET /auth/me` untuk Headmaster dan Teacher (bentuk F-25 tetap: kunci lama tidak berubah, dua kunci baru ditambahkan di dalam `school`). Tanpa perubahan skema (kolom `schools.kecamatan` dan `schools.kabupaten` berasal dari FEAT-SCHOOL-001). Tanpa endpoint baru.

## 1. Perubahan

`GET /api/v1/auth/me`, role **Headmaster** dan **Teacher**:

```json
{ "data": { "id": 7, "role": "teacher", "name": "Bu Rina", "nip": "2001",
            "school": { "id": 3, "name": "SD Negeri 1", "kecamatan": "Coblong", "kabupaten": "Kota Bandung" } } }
```

| Role | `school` sebelum | `school` sesudah |
|---|---|---|
| Headmaster, Teacher | `{id, name}` atau `null` | `{id, name, kecamatan, kabupaten}` atau `null` |
| Student | `{id, name}` atau `null` | **tidak berubah** (`{id, name}`) |
| Super Admin | tidak ada `school` | **tidak berubah** |

- `kecamatan` dan `kabupaten`: `string` atau `null` (sekolah lama yang belum diisi Super Admin bernilai `null`; **kuncinya tetap ada**, bukan hilang). Nilai teks bebas, kabupaten ditulis lengkap dengan jenisnya (SoT-Amendment bagian 7).
- Urutan kunci di dalam `school`: `id`, `name`, `kecamatan`, `kabupaten`. **Hanya empat kunci**: `premium_until` sekolah, `address`, dan field sekolah lain **tidak** ikut.
- Bila Headmaster atau Teacher tidak punya sekolah, `school` tetap `null` (tidak berubah).
- Nilai dibaca dari database pada setiap permintaan (bukan dari token). Setelah Super Admin mengubah `kecamatan` atau `kabupaten` lewat `PATCH /schools/{id}`, `GET /auth/me` berikutnya langsung memperlihatkan nilai baru dengan token yang sama.

## 2. Hak akses dan alasan

`GET /auth/me` adalah "Own data" (Matrix §9). Headmaster dan Teacher hanya melihat sekolah mereka sendiri, yang sudah tampil namanya. Penambahan dua field tidak membuka endpoint baru dan tidak mengubah `GET /schools` (tetap Super Admin saja). Student tidak diberi karena kartu dicetak oleh Teacher; Student tidak membutuhkannya.

Matrix: satu baris baru (`School Kecamatan/Kabupaten | View via GET /auth/me`; Super Admin: tidak berlaku, Headmaster: ALLOW own school, Teacher: ALLOW own school, Student: DENY) ditambahkan oleh Peninjau ke Matrix **setelah revisi 3 FEAT-DOC-003 selesai**, agar tidak bentrok dengan berkas Matrix yang sedang direvisi Pelaksana.

## 3. Catatan implementasi (untuk pelaksana kode)

- Lokasi: `app/Http/Resources/User/MeResource.php`. `schoolData()` sekarang dipakai **bersama** oleh `staffProfile()` (Headmaster dan Teacher) dan blok Student. **Jangan mengubahnya untuk semua role**: itu membocorkan `kecamatan` dan `kabupaten` ke Student dan mengubah bentuk Student. Buat metode terpisah untuk staf (mis. `staffSchoolData()`) dan biarkan `schoolData()` Student apa adanya.
- Relasi `school` dibaca lazy satu kali per permintaan (`AuthService::me()` tidak melakukan eager load); perubahan tidak boleh menambah query. Uji: `schools` dibaca tepat satu kali dan jumlah query sama untuk sekolah terisi dan kosong. (Koreksi redaksi v2: draf pertama menulis "sudah dimuat"; temuan Orang 1 pada FEAT-SCHOOL-002 benar, kesimpulannya tidak berubah.)
- Dasar cabang: kolom `schools.kecamatan` dan `schools.kabupaten` baru ada di `deploy/feat-school-001` dan `deploy/feat-school-001-audit`. Kerjakan di atas `deploy/feat-school-001-audit`.
- Risiko merge: `feat/prem-001` juga mengubah isi `GET /auth/me` (untuk Student: `is_premium`, `premium_until`). Uji dulu merge percobaan cabang ini dengan `feat/prem-001` dan `feat/prem-002` sebelum diserahkan, dan catat hasilnya.
- Tidak ada perubahan audit, skema, route, atau middleware.

## 4. Test yang diwajibkan (acuan reviewer)

1. Headmaster dan Teacher: `data.school` memuat tepat empat kunci `id`, `name`, `kecamatan`, `kabupaten`, dengan nilai bila sekolah sudah diisi.
2. Sekolah lama (belum diisi): `kecamatan` dan `kabupaten` bernilai `null`, kuncinya ada.
3. Student: `data.school` tetap `{id, name}` saja (kunci `kecamatan` dan `kabupaten` **tidak ada**).
4. Super Admin: tidak ada `school` (tidak berubah). Headmaster atau Teacher tanpa sekolah: `school` `null`.
5. Setelah `PATCH /schools/{id}` mengubah `kecamatan` dan `kabupaten`, `GET /auth/me` berikutnya (token sama) menampilkan nilai baru.
6. `schools.premium_until` dan field sekolah lain tidak muncul pada `school`.
7. Jumlah query `GET /auth/me` tidak bertambah dibanding sebelum perubahan.
8. Semua test `AuthMeTest` dan `MeStudentRombelPhotoTest` yang ada tetap hijau tanpa mengubah asersi lama.

## 5. Dampak ke dokumen lain

- `SoT-Amendment-FEAT-DF01-DF22.md`: tidak berubah (DF-06 tetap; penegasan ini hanya menutup sumber data).
- API Contract v1.4 (digabung saat rilis): ubah baris Shape `GET /auth/me` pada F-25 dan INTEG-ME-001 agar `school` Headmaster/Teacher memuat empat kunci.
- Task Board: task baru `FEAT-SCHOOL-002` (Orang 1), dependensi `FEAT-SCHOOL-001`; masuk Task Board v2.0.
- Tugas FE: FE-QR-001 dan FE-QR-002 membaca `kecamatan` dan `kabupaten` kartu satuan dari `GET /auth/me`; kartu sekelas tetap memakai `data.school` dari `POST /rombels/{id}/qr-cards`. FE sebaiknya memanggil `GET /auth/me` ulang sebelum membuat kartu agar nilai terbaru terpakai.
