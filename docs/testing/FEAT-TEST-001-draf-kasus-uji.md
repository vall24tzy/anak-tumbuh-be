# FEAT-TEST-001 — DRAF kasus uji (Orang 1, 10 Des 2026; diperbarui 12 Des 2026)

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
| A8 | Headmaster, Student; tanpa token (Super Admin lihat bagian H, DS-03) | 403 / 403 / 401 |
| A9 | Teacher berstatus inactive | 403 pada rombel mana pun |
| A10 | Header respons 200 | `Cache-Control: no-store` |
| A11 | Throttle: 6 permintaan dalam semenit, akun sama | ke-6 = 429 `rate_limit_exceeded`; akun lain tidak terpengaruh |
| A12 | Kartu satuan: `POST /qr-tokens/{student_id}/regenerate` lalu login dengan QR lama | QR lama gagal 401, QR baru berhasil |
| A13 | Cek audit di DB | satu baris `qr_regenerate` per siswa; tidak ada baris untuk request gagal |
| A14 | `data.rombel` pada 200 (Teacher dan Super Admin) | memuat `id`, `name`, dan `grade_level` (integer, sama dengan `rombels.grade_level`); field lain tidak berubah (FEAT-QR-002) |
| A15 | `data.school` bila kecamatan atau kabupaten belum diisi | kunci `kecamatan` dan `kabupaten` ada dengan nilai `null` |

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

- Ulang TEST-001 dan TEST-002 di Preview. Kriteria: **0 respons 5xx**, tanpa regresi angka lama (import 100 baris, batas login 5/menit; batas import turun dari 200 ke 100 sejak OPEN-02, 14 Des 2026).
- Catat waktu import 100 baris (batas baru, OPEN-02). Margin ke batas 10 detik pada 200 baris tipis (9,4 detik, catatan Board); jangan dinyatakan lulus tanpa angka.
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

## H. Super Admin pada kartu QR (FEAT-ADMIN-001, DS-03)

| # | Kasus | Hasil |
|---|---|---|
| H1 | Super Admin `POST /rombels/{id}/qr-cards` pada rombel sekolah mana pun | 200; hanya siswa active yang belum punya QR; `meta` sesuai |
| H2 | Rombel tahun ajaran lama / id tidak ada | 200 dengan `cards: []` untuk rombel lama; 404 untuk id tidak ada |
| H3 | Panggilan kedua | `cards: []`, `skipped_already_issued` naik |
| H4 | `POST /qr-tokens/{student_id}/regenerate` oleh Super Admin, siswa active | 200; QR lama gagal login, QR baru berhasil; satu baris audit `qr_regenerate` |
| H5 | Regenerate siswa `inactive`/`graduated` | 403; siswa tidak ada 404 |
| H6 | `GET /students` Super Admin | memuat `qr_regenerated_at` (null untuk siswa tanpa kartu) |
| H7 | Headmaster, Student, tanpa token | 403, 403, 401 |
| H8 | Throttle `qr-cards` Super Admin: 6 permintaan per menit | ke-6 = 429; akun lain tidak terpengaruh |

## I. Import Student all-or-nothing (FEAT-ADMIN-002 dan ADMIN-002b; IMP-AON-01, K1, K5)

Dijalankan untuk Teacher DAN Super Admin.

| # | Kasus | Hasil |
|---|---|---|
| I1 | File 100% valid | commit 200, `committed: true`, jumlah sesuai; siswa, akun, QR, assignment tersimpan |
| I2 | Satu baris tiap jenis kesalahan (struktural, `duplicate_assignment`, `assignment_conflict`, `cross_school_nisn`, `nisn_conflicts_with_staff_username`, NISN kembar dalam file) | commit 200, `committed: false`, `successful_rows: 0`; **nol** baris di `users`, `students`, `qr_tokens`, `student_class_assignments`, audit |
| I3 | Banyak kesalahan sekaligus | `errors[]` memuat SEMUA, berurut baris, dengan `row`, `field`, `code`, `message` |
| I4 | Preview (ADMIN-002b) pada file I2 | `errors[]` dan `can_commit: false` dengan kode yang sama seperti commit; tidak ada data tersimpan |
| I5 | Paritas: file yang sama di preview dan commit | himpunan kesalahan sama (kecuali balapan) |
| I6 | Preview lolos, lalu data berubah (NISN dibuat orang lain) sebelum commit | commit menolak seluruhnya |
| I7 | Kegagalan tak terduga di tengah commit (di PostgreSQL sungguhan, bukan `RefreshDatabase`) | rollback penuh; tidak ada data parsial |
| I8 | Dua commit bersamaan dengan NISN sama | satu berhasil atau keduanya ditolak; tidak ada duplikat |
| I9 | Teacher: `rombel_id` bukan rombel aktifnya / rombel tahun ajaran tidak aktif | 403 `forbidden` |
| I10 | Super Admin: rombel tidak ada / tahun ajaran tidak aktif | 422 `validation_failed` (preview, commit, dan `POST /students`) |
| I11 | `GET /student-imports/status/{batchId}` milik sendiri (Teacher dan Super Admin) | 200, status `done` atau `rejected` |
| I12 | Status batch milik orang lain | 404 |
| I13 | Headmaster dan Student pada semua endpoint import | 403 |
| I14 | Import guru (`POST /teachers/import`) | tetap partial (regresi) |
| I15 | `student_create`: Super Admin `POST /students` | satu baris audit; kegagalan audit tidak menggagalkan pembuatan; Teacher tidak menghasilkan audit |
| I16 | Performa: 100 baris valid dan 100 baris dengan kesalahan di Preview/Supabase | catat angka preview dan commit; target commit <= 8 detik (batas baris sudah 100, OPEN-02 diputuskan 14 Des 2026; bila tetap lebih, turunkan lagi dengan keputusan baru) |
| I17 | File tepat 100 baris dan 101 baris (preview dan commit; Student dan guru) | 100 baris diproses; 101 baris 422 `validation_failed` tanpa data tersimpan |

## J. Daftar siswa Super Admin (FEAT-ADMIN-004, K2)

| # | Kasus | Hasil |
|---|---|---|
| J1 | `GET /students` Super Admin tanpa filter | semua sekolah, `id` naik, paginasi benar |
| J2 | `school_id`, `rombel_id`, `q` (nama dan NISN, huruf besar kecil, wildcard di-escape), `premium=active|inactive` | sesuai filter; kombinasi = AND; `meta.total` sesuai |
| J3 | `premium` memakai aturan yang sama dengan `is_premium` pada 8 kombinasi (siswa/rombel/sekolah aktif atau tidak) | hasil sama dengan evaluasi premium penuh |
| J4 | Item memuat `is_premium`, `premium_until`, `premium_sources`, `rombel` | nilai mentah dan efektif benar |
| J5 | Headmaster, Teacher, Student dengan parameter baru | parameter diabaikan; hasil sama dengan tanpa parameter |
| J6 | Nilai tidak valid (`q` 1 karakter, `premium=x`, id tidak ada) | 422 `validation_failed` |
| J7 | Jumlah query | tetap saat jumlah baris naik; ukur waktu pada >= 10.000 siswa |

## K. Daftar rombel Super Admin (FEAT-ADMIN-003, DS-06)

| # | Kasus | Hasil |
|---|---|---|
| K1 | `GET /schools/{school_id}/rombels` | tiga field lama dan urutannya tetap; `wali_kelas`, `student_count`, `qr_pending_count` sesuai |
| K2 | `qr_pending_count` | sama dengan jumlah kartu yang akan diterbitkan `POST /rombels/{id}/qr-cards` |
| K3 | Jumlah query | tidak per baris |
| K4 | Role selain Super Admin | 403 |
| K5 | Rombel tahun ajaran lama (opsi C, 13 Des 2026) | `qr_pending_count` 0 dan `student_count` tetap; `POST qr-cards` pada rombel itu 200 dengan `cards: []` |
| K6 | Paritas lintas endpoint (baru bisa setelah merge) | untuk rombel tahun aktif dan tahun lama: `qr_pending_count` = jumlah `cards` yang diterbitkan `qr-cards`, termasuk siswa tanpa baris `qr_tokens` dan siswa dengan assignment aktif di dua tahun ajaran |

## L. Pembayaran: uji manual yang diminta log PAY-001 dan PAY-002 (di Preview)

| # | Kasus | Hasil |
|---|---|---|
| L1 | Dua `POST /premium/orders` serentak, siswa dan paket sama | satu pesanan; yang lain mengembalikan pesanan itu (200) |
| L2 | Dua webhook `paid` serentak, payload sama (tanda tangan dari body) | satu `processed`, satu `duplicate`; `premium_until` bertambah sekali; satu baris event |
| L3 | Throttle webhook: > 120 permintaan per menit dari satu IP | 429; IP di log bukan IP proxy (bergantung `TRUSTED_PROXIES`) |
| L4 | Cache `FakeGateway` di Preview (cache database) | status pesanan konsisten antar permintaan |

Alur sandbox end-to-end (bayar, gagal, kedaluwarsa, terlambat) tetap di FEAT-PAY-003 dengan Midtrans sandbox, bukan di dokumen ini.

## Catatan pembaruan 12 Des 2026

- Draf ini mencakup ADMIN-001 (H), ADMIN-002/002b (I), ADMIN-004 (J), ADMIN-003 (K), dan uji manual PAY-001/002 (L). Ketergantungan: FEAT-INTEG-001 (BE uji dan akun uji) dan FEAT-REVIEW-001.
- Semua rujukan "Orang 2" dan "Pemilik" dibaca sebagai pengembang backend tunggal (perubahan peran 10 Des 2026); isi bagian A sampai G tidak diubah kecuali A8.
- Draf ini belum dijalankan; hasil resmi nanti di `docs/testing/FEAT-TEST-001-result.md` dari komputer pengembang (PHP 8.3.30).

## Catatan pembaruan 14 Des 2026

- OPEN-02 diputuskan: batas import 100 baris (Student dan guru). I16 dan F diperbarui; I17 baru.
- IMP-AON-01 dan Bagian 4 disetujui Pemilik 14 Des 2026; seluruh bagian I berlaku sebagai kasus uji wajib.
- A14 dan A15 baru (FEAT-QR-002: `grade_level` pada `data.rombel`); K5 dan K6 baru (opsi C ADMIN-003, 13 Des 2026). H2 sudah sesuai opsi C.
- Draf ini belum dijalankan; hasil resmi di `docs/testing/FEAT-TEST-001-result.md` dari komputer pengembang (PHP 8.3.30).
