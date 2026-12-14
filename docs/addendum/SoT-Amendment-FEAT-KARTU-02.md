# SoT-Amendment-FEAT-KARTU-02: desain final kartu QR siswa (DISETUJUI Pemilik, 14 Des 2026)

**Tanggal:** 14 Des 2026 · **Keputusan:** KARTU-02 revisi (dinyatakan Pemilik, percakapan 14 Des 2026, dengan gambar acuan) · **Status:** DISETUJUI; dicatat atas instruksi Pemilik. Dokumen ini menuliskan desain ke SoT (menutup bagian desain dari OPEN-04) dan **menggantikan** keputusan KARTU-02 12 Des 2026 serta teks isi kartu pada DF-06 untuk bagian yang disebut di bagian 6. Dokumen ini bukan izin merge, deploy, atau rilis Production.

**Gambar acuan (final):** `docs/addendum/img/KARTU-02-acuan-14des2026.png`. Gambar adalah acuan visual utama untuk posisi, pembagian area, dan susunan kartu. Teks contoh di dalam gambar (nama siswa, sekolah, dan teks wilayah di footer kanan) hanyalah data contoh; format teks yang berlaku ada di bagian 3 dan 4.

## 1. Layout satu lembar

| Hal | Ketentuan |
|---|---|
| Kertas | A4 landscape |
| Isi lembar | tepat 4 kartu, 2 kolom x 2 baris; posisi dan susunan mengikuti gambar |
| Garis pembatas antarkartu | tetap ada (untuk membantu pemotongan) |
| Ukuran satu kartu | 148,5 x 104,5 mm |
| Warna | hitam-putih |
| Satu kartu per halaman | **tidak** (jangan diubah) |

## 2. Isi setiap kartu (dari atas ke bawah)

1. Judul **"KARTU LAPORAN"** dan di bawahnya **"Kebiasaan Anak Hebat"**, rata tengah.
2. **Nama siswa** di bawah judul, rata tengah; nama panjang boleh menjadi dua baris.
3. **Kelas** tepat di bawah nama, format **"Kelas 5 · Cendekia"** (`grade_level`, tanda titik tengah, nama rombel).
4. **Dua QR sejajar horizontal:** kiri QR web berlabel **"web anakhebat"**, kanan QR akun siswa berlabel **"akun anak"**. Di antara keduanya **tanda panah ke kanan** yang menunjukkan urutan pindai: web dulu, lalu akun anak.
5. **Footer** di bawah garis tebal: **nama SD** di kiri, **informasi wilayah** di kanan.

Tidak ada NISN, foto, logo, dan tidak ada teks alamat web pada kartu (hanya label "web anakhebat").

## 3. Sumber data

| Isi kartu | Sumber | Status BE |
|---|---|---|
| Nama SD | `school.name` | Ada: `GET /auth/me` (Teacher, Headmaster) dan `data.school` pada `POST /rombels/{id}/qr-cards` (FEAT-SCHOOL-002, FEAT-QR-001) |
| Kecamatan | `school.kecamatan` | Ada (kolom `schools.kecamatan`, FEAT-SCHOOL-001) |
| Kabupaten/kota | `school.kabupaten` | Ada (kolom `schools.kabupaten`) |
| Nama siswa | `fullname` (dari `cards[].fullname` atau daftar siswa) | Ada |
| Kelas | `grade_level` dan nama rombel | **`grade_level` belum ada pada `data.rombel` di `qr-cards`**: ditambahkan oleh **FEAT-QR-002** (lihat bagian 5). Kartu satuan: dari daftar rombel (`GET /rombels`, atau `GET /schools/{id}/rombels` untuk Super Admin) |
| QR "akun anak" | `qr_payload` per siswa | Ada |
| QR "web anakhebat" | alamat tetap `https://anak-tumbuh-fe.vercel.app` | Dibuat FE; sama di semua kartu |

## 4. Format teks dan batas panjang

- Footer kanan: **`Kecamatan {school.kecamatan}, {school.kabupaten}`**. Contoh wajib terlihat: `Kecamatan Pangalengan, Kabupaten Bandung Barat`.
- `school.kecamatan` berisi **nama kecamatan saja, tanpa awalan "Kecamatan"** (contoh `Pangalengan`). FE menambahkan label "Kecamatan". Bila nilai tersimpan sudah memuat awalan, FE tidak menggandakannya.
- `school.kabupaten` memuat **jenis wilayah lengkap** (contoh `Kabupaten Bandung Barat` atau `Kota Bandung`); FE menampilkannya apa adanya.
- Batas panjang di backend (tidak ada validasi wilayah lain; teks bebas, DF-06): `school.name` maks 150 karakter, `school.kecamatan` maks 100, `school.kabupaten` maks 100. Teks footer kanan terpanjang yang mungkin: `Kecamatan ` (10) + 100 + `, ` (2) + 100 = 212 karakter. FE menguji tampilan dengan nilai sepanjang itu (huruf dikecilkan atau dua baris, tanpa merusak tata letak).
- BE **tidak** menolak awalan "Kecamatan" pada input: itu konvensi pengisian oleh Super Admin (petunjuk di form sekolah), bukan aturan yang ditegakkan. Konsekuensi: nilai yang salah ketik tampil apa adanya, kecuali penjagaan FE di atas.
- Nilai `kecamatan` atau `kabupaten` yang kosong (`null`): kartu menampilkan peringatan, bukan teks "null", dan tetap bisa dicetak.

## 5. Dampak backend

- Tidak ada perubahan skema database.
- **FEAT-QR-002 (baru):** `POST /rombels/{rombel_id}/qr-cards` menambah `data.rombel.grade_level` (integer). Perubahan bersifat additive; field lain tidak berubah. Perubahan pada addendum FEAT-QR-001 bagian 1.4 dan Contract v1.4.
- `GET /auth/me` (Teacher, Headmaster) dan `data.school` pada `qr-cards` sudah memuat `{id, name, kecamatan, kabupaten}`; tidak ada perubahan.
- Pelaksana tugas BE dan FE ada di Task Board; FE boleh menyiapkan desain sekarang, integrasi `grade_level` menunggu FEAT-QR-002 di BE uji.

## 6. Yang digantikan (riwayat dipertahankan)

| Sumber | Teks lama | Berlaku sekarang |
|---|---|---|
| KARTU-02 (12 Des 2026) | dua QR dengan **garis pemisah vertikal**; nama dan kelas **di bawah QR kanan**; "tanpa tanda panah" | tanda panah ke kanan di antara dua QR; nama dan kelas di bawah judul (bagian 2) |
| DF-06 (isi kartu) | judul "Kartu laporan kebiasaan anak hebat"; footer "Nama Kecamatan - Nama Kabupaten" | judul "KARTU LAPORAN / Kebiasaan Anak Hebat"; footer `Kecamatan {kecamatan}, {kabupaten}`; label kelas "Kelas 5 · Cendekia" |
| Tugas FE FE-QR-003 AC (10) | "tanpa ... tanda panah" | lihat Tugas FE v2.1 |

Tidak berubah: A4 landscape 2 x 2, 148,5 x 104,5 mm, hitam-putih, garis footer tebal, koreksi galat QR level M, QR akun memakai `qr_payload` unik siswa, QR web memakai `https://anak-tumbuh-fe.vercel.app`, tanpa NISN, foto, logo. Ukuran QR: sementara 3,5 cm (ukuran simbol) untuk kedua QR; final setelah uji cetak dan pindai (FE-QR-004; OPEN-04 bagian ukuran, tidak menahan).

## 7. Persetujuan

| Keputusan | Disetujui oleh | Tanggal |
|---|---|---|
| KARTU-02 revisi: layout, isi kartu, sumber data, format footer dan label kelas (bagian 1 sampai 4); FEAT-QR-002 (bagian 5) | Faisal Nisrina (Pemilik) | 14 Des 2026 |

Persetujuan dinyatakan Pemilik secara tertulis pada percakapan 14 Des 2026 dan dicatat ke berkas ini atas instruksinya.
