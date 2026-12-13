# FEAT-ADMIN-001: Super Admin pada kartu QR sekelas, regenerate satuan, dan qr_regenerated_at

**Tanggal:** 10 Des 2026 · **Dasar:** `SoT-Amendment-FEAT-ADMIN-DS01-DS08.md` (ditandatangani 10 Des 2026; DS-03, DS-04, DS-07, bagian 2.1), Matrix v5.4 DRAF #69, #70, #84. **Cabang:** `deploy/feat-admin-001` dari `deploy/feat-qr-001` (df5a452). Cakupan hanya bagian QR; ADMIN-002 dan ADMIN-003 tidak disentuh.

## 1. Perubahan
| Endpoint | Sebelum | Sesudah |
|---|---|---|
| `POST /rombels/{rombel_id}/qr-cards` | Teacher own active rombel | Teacher (tetap) + **Super Admin (global)** |
| `POST /qr-tokens/{student_id}/regenerate` | Teacher own active rombel | Teacher (tetap) + **Super Admin (global)** |
| `GET /students`, field `qr_regenerated_at` | Teacher | Teacher + **Super Admin**; hanya list, bukan `GET /students/{id}` |

Tanpa endpoint QR baru, tanpa migration, tanpa dependensi composer. Respons, throttle 5 per menit per akun (limiter `qr-cards`; urutan `jwt`, `role`, throttle tetap), `Cache-Control: no-store`, kunci FOR UPDATE, transaksi, dan audit setelah commit tidak berubah. Audit tetap `qr_regenerate` per siswa; aktor otomatis user Super Admin. Tidak ada cetak ulang seluruh kelas (DS-04, DF-04).

## 2. Kode
- `routes/v1/qr-token.php`: `role:teacher,super_admin` pada kedua route.
- `QrCardService::resolveRombel()`: Super Admin memakai `Rombel::find` (404 bila tidak ada); cabang Teacher tidak berubah.
- `QrTokenService::regenerate()`: Super Admin tanpa cek scope guru, 404 bila siswa tidak ada; cabang Teacher tidak berubah dan tetap tanpa kunci baris.
- `StudentListResource`: field untuk `teacher` dan `super_admin`; `StudentService::index()` Super Admin kini `with('qrToken')` (tanpa N+1).
- Komentar header `QrTokenController` dan `StudentListResource` disesuaikan.

## 3. Keputusan pemilik atas gap (10 Des 2026)
1. **Dua asersi lama diubah** karena DS membalik hak itu: Super Admin dikeluarkan dari daftar larangan di `QrCardsTest::role_selain_teacher_403_...` dan `StudentListQrRegeneratedAtTest` (test kedua diganti nama menjadi `headmaster_dan_student_tidak_melihat_field`). Asersi Headmaster dan Student tidak berubah; hak Super Admin diuji di `SuperAdminQrTest`.
2. **Perilaku Teacher dipertahankan:** rombel lain di sekolah yang sama **403**, rombel sekolah lain atau tidak ada **404**. DS bagian 2.1 dan AC board baris 20 menulis "404 identik" untuk Teacher ke rombel lain; **teks itu perlu diluruskan** menjadi pemetaan di atas (tidak saya ubah di sini; berkas DS ada di cabang `docs/feat-admin`).
3. **Tanpa batas Academic Year aktif untuk Super Admin:** rombel yang ditemukan diproses, termasuk rombel tahun ajaran lama (DS 2.1 tidak membatasinya pada `qr-cards`).
4. **Regenerate satuan oleh Super Admin hanya untuk siswa `active`:** `inactive` atau `graduated` ditolak **403** (`forbidden`). Ini aturan yang tidak tertulis di DS; dicatat sebagai keputusan pemilik. Siswa tidak ada: 404.
5. **Throttle tetap 5 per menit per akun.**

## 4. Test
`tests/Feature/Student/SuperAdminQrTest.php` (12 test): hasil Super Admin sama dengan Teacher (bentuk, urutan, meta, no-store); `qr_payload` lolos login QR dan audit beraktor Super Admin; rombel tahun lama diproses dan rombel tidak ada 404; hanya siswa belum punya QR dan panggilan kedua kosong; Headmaster dan Student 403 pada kedua endpoint tanpa perubahan data; Teacher tidak berubah (403/404); throttle 5 per menit per akun (akun lain tidak terpengaruh); regenerate satuan dan token lama mati; inactive/graduated 403 dan tidak ada 404; `qr_regenerated_at` di list saja dengan format sama dengan Teacher; tanpa N+1; hanya dua route QR (tidak ada endpoint baru).

## Pembaruan 13 Des 2026 (dua keputusan Pemilik)

Teks di atas tidak diedit (riwayat). Untuk dua hal berikut, bagian ini yang berlaku.

### A. Regenerate Super Admin hanya siswa `active` (penegasan, bukan perubahan perilaku)

Aturan di bagian 3 butir 4 kini juga tertulis di SoT: `SoT-Amendment-FEAT-ADMIN-DS01-DS08.md` bagian 7 (13 Des 2026), Matrix #84 (J85), Business Rules 29 dan 36, Final Checklist, dan Changelog v5.4. Kode dan test tidak berubah untuk aturan ini.

**Bahan API Contract v1.4** (bagian kartu satuan, addendum kartu QR §1.6, dan baris regenerate di §10 dan §17): `POST /qr-tokens/{student_id}/regenerate`: Teacher (siswa di own active rombel) dan Super Admin (global, **hanya siswa `active`**). Siswa `inactive` atau `graduated`: 403 `forbidden` (kode yang sudah ada); siswa tidak ada: 404 `not_found`.

### B. Opsi C: tahun ajaran aktif ditegakkan untuk kartu sekelas (menggantikan bagian 3 butir 3)

Bagian 3 butir 3 (Super Admin boleh memproses rombel tahun ajaran lama) **digantikan**. Syarat addendum `API-Contract-v1.3-Addendum-FEAT-QR-Cards-School` bagian 1.2 butir 2 berlaku untuk semua pemanggil: siswa diproses hanya bila assignment-nya `active` pada Academic Year yang `is_active` di sekolahnya. Alasan: aktivasi tahun ajaran baru tidak menutup assignment siswa (hanya lifecycle dan PATCH Teacher yang menutupnya), sehingga rombel tahun lama masih bisa berisi assignment `active`; tanpa syarat ini Super Admin dapat menerbitkan kartu bernama kelas lama untuk siswa yang sudah pindah, dan token mentah tidak bisa diambil ulang.

| Kondisi | Perilaku |
|---|---|
| Teacher (rombel aktifnya) | Tidak berubah. |
| Super Admin, rombel tahun ajaran aktif | Tidak berubah. |
| Super Admin, rombel tahun ajaran lama (atau sekolah tanpa tahun ajaran aktif) | 200, `cards: []`, `meta.total` 0, `meta.skipped_already_issued` 0; tidak ada token berubah, tidak ada audit. |
| Super Admin, rombel tidak ada | 404 `not_found` (tidak berubah). |
| Siswa dengan assignment `active` di rombel tahun lama dan di rombel tahun aktif | Hanya lewat rombel tahun aktif. |

- **Kode:** `QrCardService::issueForRombel()`: kueri siswa menambah `whereIn('academic_year_id', <Academic Year is_active sekolah rombel>)` pada assignment; `resolveRombel()` hanya komentar. Tanpa kode galat baru, tanpa perubahan bentuk respons, tanpa migration.
- **Test:** `SuperAdminQrTest` (14 test): test rombel tahun lama diubah dari "diproses" menjadi `cards: []` tanpa token berubah; tambahan test siswa dengan assignment aktif di dua tahun ajaran dan test sekolah tanpa tahun ajaran aktif.
- **Dampak FE:** bentuk respons sama. Perubahan hanya pada isi: rombel tahun lama kini `cards: []`; FE Super Admin sebaiknya menonaktifkan tombol cetak bila `qr_pending_count` (ADMIN-003) 0. Tugas FE di Board belum saya baca.
- **Draf kasus uji FEAT-TEST-001 H2** (rombel lama = `cards: []`) kini sesuai; tidak ada perubahan di draf itu.
