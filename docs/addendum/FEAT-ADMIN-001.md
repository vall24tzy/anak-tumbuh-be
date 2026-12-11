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
