# FEAT-TEST-001 — DRAF kasus uji (Orang 1, 10 Des 2026)

**Status: DRAF, belum dijalankan.** Tidak ada hasil test di dokumen ini. FEAT-TEST-001 berstatus MENUNGGU DEPENDENCY (Board v1.9): FEAT-REVIEW-001, FE-QR-003, FE-PREM-002. Draf ini hanya persiapan; eksekusi menunggu semuanya DONE dan merge ke pilot. Hasil resmi nanti di `docs/testing/FEAT-TEST-001-result.md` dari komputer Pemilik/Orang 1, bukan sandbox.

Sumber: Board v1.9 baris FEAT-TEST-001 AC (1)-(4), addendum FEAT-QR-001 (bagian 1 dan 3), addendum FEAT-SCHOOL-002, log FEAT-PREM-001/002, route `premium.php` dan `gamification.php` di `feat/prem-002`, SoT-Amendment bagian 8.

## Gap yang harus diputuskan dulu

1. **Koleksi TEST-002 tidak ada di `deploy/vercel-pilot` (e98fc26).** Hanya ada di `deploy/feat-qr-001` dan `deploy/feat-school-001-audit` (`docs/postman/TEST-002.postman_collection.json`). Koleksi TEST-001 ada di `docs/testing/`. AC Board berbunyi "tambah ke koleksi TEST-002": tentukan koleksi dasar setelah urutan merge.
2. **AC (1) tidak memuat FEAT-SCHOOL-002 (kecamatan/kabupaten di `/auth/me` staf) maupun pembayaran.** Bagian B di bawah saya tambahkan sebagai usulan; pembayaran sengaja tidak saya draf karena ada task sendiri (FEAT-PAY-003, sandbox).
3. **Akun uji:** premium vs non-premium butuh dua siswa di rombel yang sama. Tingkat premium (siswa/rombel/sekolah) diatur lewat Super Admin; pilih sekolah uji yang tidak premium sekolah-lebar untuk kasus non-premium.

## A. Kartu QR sekelas `POST /rombels/{id}/qr-cards`

| # | Kasus | Hasil yang diharapkan |
|---|---|---|
| A1 | Teacher, rombel aktifnya, ada siswa aktif belum pernah QR | 200, `cards` hanya siswa itu, urut `fullname`, `meta.total` dan `meta.skipped_already_issued` sesuai |
| A2 | Panggilan kedua pada rombel yang sama | 200, `cards: []`, `total: 0`, `skipped_already_issued` naik |
| A3 | `qr_payload` dari A1 ke `POST /auth/login/student/qr` | 200 login berhasil |
| A4 | Siswa `inactive`/`graduated` di rombel | tidak ikut kartu, token tidak berubah |
| A5 | Rombel kosong | 200, `cards: []` |
| A6 | Teacher rombel lain di sekolah sama | 403 `forbidden` |
| A7 | Rombel sekolah lain / id tidak ada | 404 `not_found`, respons identik |
| A8 | Headmaster, Super Admin, Student; tanpa token | 403 / 403 / 403 / 401 |
| A9 | Teacher berstatus inactive | 403 pada rombel mana pun |
| A10 | Header respons 200 | `Cache-Control: no-store` |
| A11 | Throttle: 6 permintaan dalam semenit, akun sama | ke-6 = 429 `rate_limit_exceeded`; akun lain tidak terpengaruh |
| A12 | Kartu satuan: `POST /qr-tokens/{student_id}/regenerate` lalu login dengan QR lama | QR lama gagal 401, QR baru berhasil |
| A13 | Cek audit di DB | satu baris `qr_regenerate` per siswa; tidak ada baris untuk request gagal |

## B. Kecamatan dan kabupaten (SCHOOL-001) + `/auth/me` staf (SCHOOL-002, usulan)

| # | Kasus | Hasil |
|---|---|---|
| B1 | SA `POST /schools` dengan dan tanpa kecamatan/kabupaten | 201, nilai tersimpan atau `null`; tidak ada baris audit |
| B2 | SA `PATCH /schools/{id}` hanya `name` / hanya `kecamatan` / hanya `kabupaten` / kombinasi | 200; audit satu baris per field yang berubah |
| B3 | `{"kecamatan": null}` dan `""` | 200, nilai terhapus |
| B4 | Body tanpa ketiga field; `address` atau `premium_until` ikut | 422 `validation_failed`; 422 `protected_field` |
| B5 | Lebih dari 100 karakter | 422 |
| B6 | Role selain SA | 403; tanpa token 401; id tidak ada 404 |
| B7 | `GET /auth/me` Headmaster dan Teacher | `school` memuat tepat `id,name,kecamatan,kabupaten` |
| B8 | `GET /auth/me` Student | `school` hanya `{id,name}` |
| B9 | Setelah B2, `/auth/me` dengan token yang sama | nilai baru langsung tampil |
| B10 | Sekolah lama (belum diisi) | `kecamatan` dan `kabupaten` `null`, kunci ada |

## C. Premium tiga tingkat (PREM-001), semua oleh Super Admin

Endpoint: `PATCH /students/{id}/premium`, `POST /students/premium/bulk`, `PATCH /rombels/{id}/premium`, `PATCH /schools/{id}/premium`, `GET /schools/{school_id}/rombels`.

| # | Kasus | Hasil |
|---|---|---|
| C1 | Set premium siswa saja / rombel saja / sekolah saja | siswa premium pada `/auth/me` dan `/dashboard/student` (`is_premium`, `premium_until`) |
| C2 | Kombinasi: siswa kedaluwarsa + rombel aktif | premium (salah satu aktif cukup) |
| C3 | `premium_until` masa lalu | diterima, siswa dianggap non-premium (K-2) |
| C4 | Batas tepat waktu (until == T, T+1 detik, T-1 detik) | sesuai addendum; waktu acuan UTC |
| C5 | Role selain SA pada semua endpoint | 403; tanpa token 401 |
| C6 | Audit | `student_premium_update`, `rombel_premium_update`, `school_premium_update`; rombel dan sekolah memuat `entity_type` dan `entity_id` |
| C7 | Perubahan premium dengan token siswa yang sama (tanpa login ulang) | berlaku pada request berikutnya |
| C8 | `GET /schools/{school_id}/rombels` | hanya SA; tidak membuka CRUD rombel (Matrix #16 tetap) |

## D. Dua akun siswa (premium dan non-premium) pada endpoint terkunci (PREM-002)

| # | Endpoint | Premium | Non-premium |
|---|---|---|---|
| D1 | `GET /gamification/me` | 200 | 403 `premium_required` |
| D2 | `GET /rankings/rombel` dan `/angkatan` | 200 | 403 `premium_required` (juga bila `academic_year_id` salah) |
| D3 | `GET /dashboard/student`, `GET /students`, `GET /students/{id}` (sendiri) | `poin` dan level terisi | `poin: null`, `gamification_level: null`, kunci ada |
| D4 | `POST /habits/{id}/entries`, `POST /bermasyarakat/entries`, `GET /habits/entries`, `GET /habits`, panduan | 200/201 | **tidak terkunci**, `poin_awarded` tetap tampil |
| D5 | Poin tetap dihitung untuk non-premium | `students.poin` naik; setelah dijadikan premium, `poin` yang tampil sudah mencerminkan isian sebelumnya |
| D6 | Teacher pada ranking | tidak terpengaruh, melihat semua siswa |
| D7 | Headmaster/SA pada ranking dan `gamification/me` | 403 `forbidden` |

## E. Ranking campuran

| # | Kasus | Hasil |
|---|---|---|
| E1 | Rombel berisi premium dan non-premium; Student premium memanggil | hanya siswa premium tampil; `meta.total` ikut baris yang tampil; paginasi benar |
| E2 | Pemanggil premium selalu tampil sendiri, termasuk bila sendirian | 1 baris |
| E3 | Teacher pada rombel yang sama | seluruh siswa tampil |
| E4 | Nama siswa non-premium | tidak pernah muncul untuk Student mana pun |
| E5 | Angkatan lintas rombel dengan premium tingkat kelas dan sekolah | sesuai aturan yang sama dengan C |

## F. Regresi (AC 2)

- Ulang TEST-001 dan TEST-002 di Preview. Kriteria: **0 respons 5xx**, tanpa regresi angka lama (import 150 dan 200 baris, batas login 5/menit).
- Catat waktu import 200 baris. Margin ke batas 10 detik tipis (9,4 detik, catatan Board); jangan dinyatakan lulus tanpa angka.
- Suite penuh `php artisan test` pada commit rilis: 0 gagal (di lokal).

## G. Pemeriksaan manual / di Preview (AC 3 dan bukti yang belum ada)

| # | Pemeriksaan | Catatan |
|---|---|---|
| G1 | Kartu cetak A4 dipindai di minimal 2 HP, login berhasil | AC (3); dikerjakan FE-QR-004, hasil dilaporkan ke Orang 2 |
| G2 | Dua permintaan `qr-cards` serentak pada rombel yang sama | Membuktikan `FOR UPDATE` (SoT bagian 8). Hasil yang diharapkan: tidak ada siswa yang tokennya terbit dua kali; salah satu permintaan mendapat `skipped_already_issued`. **Belum terbukti**, tidak bisa diuji di `RefreshDatabase` |
| G3 | Waktu respons `qr-cards` rombel besar ke Supabase | Catat angka; batas fungsi Vercel 10 detik |
| G4 | Limiter `qr-cards` (cache database) di Preview | Kunci per akun, bukan bucket `anon`; periksa `TRUSTED_PROXIES` |
| G5 | Ranking dengan data besar | Probe PREM-002 belum dengan 3.000 rombel (log PREM-002); jalankan `RUN_PERF=1` di lingkungan yang setara |
| G6 | `qr_payload` tidak muncul di log aplikasi/akses Vercel | Cek log setelah A1 |

## Dikecualikan dari draf ini

Pembayaran (PAY-001/002/004): task dan sandbox sendiri (FEAT-PAY-003), terkunci DF-22 dan DF-20. Catatan C-3 s/d C-8 review DOC-003 masuk AC PAY-001/002, bukan di sini.

## Pembaruan 12 Des 2026

- **Kasus Super Admin belum dimasukkan.** Task Board v2.0 (K4) meminta kasus Super Admin pada fitur kartu QR (hak sesuai dokumen DS, scope global, role lain 403, kartu kosong untuk siswa yang sudah punya, cetak ulang hanya per siswa). Dokumen DS dan cabang `deploy/feat-admin-001` belum dibaca saat draf ini ditulis, jadi kasusnya tidak saya karang di sini. Tambahkan setelah dokumen itu dibaca.
- **Pembayaran tetap di luar draf ini.** FEAT-PAY-001 selesai (826 lulus lokal) dan FEAT-PAY-002/003/004 punya uji sendiri; DF-22 = Midtrans (SoT FEAT bagian 11).
- **Peran:** semua rujukan "Orang 2" dan "Pemilik" pada draf ini dibaca sebagai pengembang backend tunggal (perubahan peran 10 Des 2026); isi draf tidak diubah.
