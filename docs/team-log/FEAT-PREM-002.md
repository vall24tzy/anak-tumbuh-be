# FEAT-PREM-002 — Log

**Status:** kode dan test sudah **dijalankan** (4 Des 2026): filter `Premium` 70 test 0 gagal, suite penuh 773 test 0 gagal, probe performa sudah diukur (hasil di bagian "Hasil uji"). **Menunggu:** review silang Orang 1 dan **keputusan Pemilik atas AC (7)** (saringan premium terukur 3 sampai 5 kali lebih lambat di SQL pada skenario premium tingkat siswa dan kelas; selisih absolut kecil). **Jangan di-merge**: urutan merge yang disepakati FEAT-AUDIT-001, FEAT-SCHOOL-001, FEAT-QR-001, FEAT-PREM-001, baru FEAT-PREM-002; merge juga menunggu tanda tangan SoT-Amendment-FEAT bagian 5 sampai 7.
**PIC:** Orang 2 · **Reviewer:** Orang 1 · **Cabang:** `feat/prem-002` (dari `feat/prem-001`; PREM-001 belum di-merge, jadi rebase mengikuti urutan merge) · **Dasar:** `SoT-Amendment-FEAT-DF01-DF22.md` (DF-10 s/d DF-15), `API-Contract-v1.3-Addendum-FEAT-Premium.md` bagian 4 dan 6, Matrix v5.4 #75, #76, #77

## Ringkasan

- **Middleware `premium`** (`EnsurePremium`, alias di `bootstrap/app.php`): Student non-premium mendapat **403 `premium_required`** (`message`: "Fitur ini hanya untuk siswa premium.", `details`: `[]`). Dipasang setelah `jwt` dan `role:...`, jadi urutan pemeriksaan: JWT, role, **premium**, baru validasi request. Student non-premium dengan `academic_year_id` salah tetap mendapat `premium_required`. Teacher melewati middleware tanpa perubahan. Status dibaca dari database pada tiap request (bukan dari JWT).
- **`GET /gamification/me`**: `role:student` + `premium`. SA, HM, Teacher tetap 403 `forbidden`.
- **`GET /rankings/rombel`, `GET /rankings/angkatan`**: `role:teacher,student` + `premium`. Untuk pemanggil **Student**, ranking hanya memuat siswa **premium pada T** (`PremiumResolver::wherePremium`, penyaringan di query sehingga `meta.total` dan pagination mengikuti baris yang tampil). Definisi rombel/angkatan, urutan (`poin DESC, name ASC, id ASC`), dan bentuk baris tidak berubah. Teacher tetap melihat seluruh siswa. Pemanggil premium selalu ikut tampil. Nama siswa non-premium tidak pernah tampil kepada Student mana pun.
- **`poin` dan `gamification_level` menjadi `null`** (key tetap ada) untuk Student non-premium pada `GET /dashboard/student`, `GET /students` (daftar), dan `GET /students/{id}` (sendiri). Penyamaran di **satu tempat**: `DashboardService` untuk dashboard, `StudentResource` untuk dua endpoint siswa (`StudentListResource` mewarisinya). Penentuan berdasarkan **role pemanggil**: SA, HM, Teacher (termasuk lewat `POST/PATCH /students`) selalu melihat `poin`. Status tidak diketahui diperlakukan non-premium (fail-closed).
- **Tidak dikunci (DF-10, DF-11):** `POST /habits/{id}/entries`, `POST /bermasyarakat/entries`, `GET /habits/entries`, `GET /bermasyarakat/entries`, `GET /habits`, `GET /rombels/{id}/habit-guides`; `poin_awarded` per entri tetap tampil. **Poin tetap dihitung** untuk semua siswa (DF-12): `students.poin` dan level naik seperti biasa; hanya tampilan yang dikunci.
- **`PremiumResolver::wherePremium()`**: varian SQL dari aturan yang SAMA dengan `evaluate()` (EXISTS berkorelasi, tanpa join tambahan, jadi tidak menggandakan baris). Dikunci test kesetaraan terhadap varian PHP (8 kombinasi + kasus tepi). `PremiumResolver::now()` kini membulatkan T ke detik penuh (nilai `premium_until` selalu detik penuh), supaya PHP dan SQL tidak berbeda pada pecahan detik. Tidak ada migration baru.

## Inventaris `poin`, level, ranking (hasil `git grep` pada cabang ini)

| Tempat | Endpoint | Student premium | Student non-premium | Role lain |
|---|---|---|---|---|
| `GamificationResource` | `GET /gamification/me` | 200 | **403 `premium_required`** | 403 `forbidden` (tidak berubah) |
| `GamificationResource` | `GET /students/{id}/gamification` | n/a (role) | n/a (role) | SA/HM/Teacher 200, tidak berubah |
| `RankingEntryResource`, `RankingService` | `GET /rankings/rombel`, `/angkatan` | 200, hanya siswa premium | **403 `premium_required`** | Teacher 200 semua siswa; HM/SA 403 `forbidden` |
| `DashboardService::forStudent` | `GET /dashboard/student` | seperti sebelumnya | `poin: null`, `gamification_level: null` | n/a |
| `StudentResource` (+ `StudentListResource`) | `GET /students`, `GET /students/{id}` | `poin` seperti sebelumnya | `poin: null` (baris sendiri) | SA/HM/Teacher: `poin` tampil |
| `StudentResource` | `POST/PATCH /students`, reset password, lifecycle (Teacher) | n/a | n/a | tidak disamarkan |
| `HabitEntryResource`, `BermasyarakatEntryResource` | POST/GET entri | `poin_awarded` tampil | **`poin_awarded` tetap tampil** | tidak berubah |
| `HabitRecapService` (`total_poin`) | `GET /habits/recap` | n/a (Student 403 role) | n/a | Teacher saja, tidak berubah |
| `StudentHabitService` (`increment('poin')`) | penulisan poin | dihitung | **tetap dihitung** | n/a |

Tidak ditemukan keluaran `poin`/level/ranking lain pada `app/Http` dan `app/Services`.

## File

Baru: `app/Http/Middleware/EnsurePremium.php`, `tests/Feature/Premium/{PremiumGatingTest,PremiumResolverSqlTest,RankingPerformanceProbeTest}.php`, `docs/team-log/FEAT-PREM-002.md`.
Diubah: `bootstrap/app.php` (alias), `routes/v1/gamification.php`, `app/Services/Gamification/RankingService.php`, `app/Services/Dashboard/DashboardService.php`, `app/Http/Resources/Student/StudentResource.php`, `app/Services/Premium/PremiumResolver.php`.
Diubah (test lama): `tests/Concerns/CreatesGamificationFixtures.php` (`makeSchool()` kini membuat sekolah premium tingkat sekolah sampai 2099-12-31, supaya semua siswa fixture premium dan ekspektasi `GamificationLevelTest`, `RankingTest`, `DashboardStudentTest` tidak berubah), `tests/Feature/Premium/PremiumFieldsTest.php` (hanya komentar), `tests/Concerns/PremiumTestHelpers.php` (helper `api()` memuat ulang user dari database pada tiap panggilan; lihat Hasil uji putaran 1).

## Test baru (19; 18 berjalan, 1 probe dilewati kecuali `RUN_PERF=1`)

- `PremiumGatingTest` (16): `gamification/me` (premium tiap tingkat, 403 `premium_required` dan bentuk baku, role lain `forbidden`, perubahan berlaku pada token yang sama termasuk kedaluwarsa); ranking (urutan pemeriksaan `premium_required` sebelum validasi, rombel dan angkatan hanya premium, Teacher melihat semua, `meta.total` berbeda, HM/SA 403, premium sendirian satu baris, premium tingkat kelas dan sekolah, paginasi); dashboard `null`; `GET /students` list dan detail (null untuk Student non-premium, tampil untuk SA/HM/Teacher dan Student premium); POST/PATCH siswa tidak disamarkan; `students/{id}/gamification` tidak berubah; alur isi kebiasaan penuh untuk non-premium (`poin_awarded` tampil, `students.poin` naik 70, riwayat, `GET /habits`, panduan 200).
- `PremiumResolverSqlTest` (2): kesetaraan `wherePremium` dan varian PHP (8 kombinasi, tepat T, T+1 detik, kedaluwarsa, tanpa assignment, assignment `ended`, rombel tahun tidak aktif, sekolah lain); nama tabel tidak valid ditolak.
- `RankingPerformanceProbeTest` (1): AC (7), lihat di bawah.

## Hasil uji

Lingkungan: PHP 8.3.30 (ZTS, Windows); PostgreSQL uji lokal port 5434; database uji khusus `anak_tumbuh_feat_prem2` (bukan Supabase); `DB_URL` dan `DB_DIRECT_URL` kosong; tanpa `.env` (label "warning" pada tiap test berasal dari PHP yang mencoba membuka `.env` yang memang tidak ada; yang menentukan adalah 0 failed).

1. **Filter `Premium`, putaran 1:** `3 failed, 67 warnings (533 assertions)`. Tiga test `PremiumGatingTest` gagal karena `poin` terbaca basi (0, 0, dan 35 padahal seharusnya 100, 120, dan 70): helper test memakai instance `User` yang sama berulang kali dengan relasi `student` yang sudah ter-cache, sehingga `poin` yang diubah lewat database atau request lain terbaca basi di proses test yang sama. Di produksi tiap request memuat ulang. Kode aplikasi tidak diubah; helper `PremiumTestHelpers::api()` diperbaiki agar memuat ulang user dari database pada tiap panggilan. (Satu hal belum saya pahami sepenuhnya: iterasi pertama pada test `gamification me student premium dari tiap tingkat` lulus walau penyebab di atas; perbaikan membuat ketiganya konsisten, hasilnya di putaran 2.)
2. **Filter `Premium`, putaran 2 (setelah perbaikan helper):** **70 test, 0 gagal** (`70 warnings (539 assertions)`). Satu dari 70 adalah probe performa yang tubuhnya dilewati tanpa `RUN_PERF=1` (tampil berlabel warning, 0,06 detik).
3. **Suite penuh:** **773 test, 0 gagal** (`768 warnings, 5 passed (4886 assertions)`, 149,04 detik) = dasar 754 + 19 test baru. Semua test lama ikut lulus, termasuk `RankingTest`, `GamificationLevelTest`, `DashboardStudentTest` (bergantung pada perubahan fixture `makeSchool()`), `StudentListQrRegeneratedAtTest`, dan `FrameworkAdvisoryGuardTest`.
4. **Probe performa (AC 7)**, dijalankan terpisah dengan `RUN_PERF=1`: 3.151 siswa total, 1.051 di sekolah sasaran (30 rombel grade 7), 15 pengulangan, median dalam ms, data sintetis, PostgreSQL lokal. Berkas mentah: `storage/perf-prem-002.txt` (tidak ikut repo).

| Skenario | HTTP Teacher (tanpa saringan) | HTTP Student premium (dengan saringan) | SQL tanpa saringan | SQL dengan saringan |
|---|---|---|---|---|
| P1 semua premium (tingkat sekolah) | 19,15 | 19,59 | 3,77 | 4,10 (+9%) |
| P2 separuh premium (tingkat siswa) | 18,05 | 34,19 | 3,30 | 11,23 (3,4 kali) |
| P3 separuh rombel premium (tingkat kelas) | 18,96 | 49,36 | 3,63 | 18,66 (5,1 kali) |

`EXPLAIN (ANALYZE, BUFFERS)` skenario P3: 2,0 ms tanpa saringan vs 16,4 ms dengan saringan; `shared hit` 4.832 vs 11.133. Penyebabnya klausa tingkat kelas (`EXISTS` berkorelasi): dijalankan **sekali per siswa kandidat** (1.050 kali), tiap kali dengan `Seq Scan` pada `rombels` (75 baris tersaring) dan dievaluasi sebelum top-N sort (semua kandidat angkatan diperiksa). Biayanya sebanding dengan jumlah siswa kandidat (satu angkatan), bukan total siswa di tabel. Klausa tingkat sekolah murah (subplan ter-hash, dijalankan sekali), sehingga P1 hampir tanpa selisih. Rencana eksekusi dasar (tanpa saringan) memakai indeks yang sudah ada (`idx_sca_active_rombel`, `students_pkey`) dan tidak berubah.

**Penilaian AC (7)** ("diukur dan dilaporkan; tidak lebih lambat dari angka dasar secara berarti"): *diukur dan dilaporkan*: ya. *Tidak lebih lambat secara berarti*: **secara relatif tidak** (SQL 3,4 dan 5,1 kali lebih lambat pada P2 dan P3); **secara absolut kecil** (tambahan 16 sampai 30 ms HTTP pada 1.051 siswa kandidat; total di bawah 50 ms). Skala uji kecil (satu angkatan 1.051 siswa, mesin lokal, bukan Supabase), jadi angka produksi belum diketahui. **Keputusan Pemilik diperlukan:**

1. Terima apa adanya (dampak absolut kecil), atau
2. Optimasi kecil (**belum dikerjakan dan belum diuji**): ubah klausa tingkat kelas di `wherePremium()` menjadi subquery tak-berkorelasi (`students.id IN (SELECT ...)`, dieksekusi sekali sebagai subplan ter-hash, pola yang sama dengan klausa sekolah); aturannya tidak berubah dan dijaga `PremiumResolverSqlTest`; lalu probe diulang. Rekomendasi saya: opsi ini.
3. Indeks baru lewat errata terpisah (errata DB bagian 2): tidak direkomendasikan, karena biayanya ada pada pengulangan subquery, bukan pada kurangnya indeks.

## Keputusan teknis yang saya ambil (mohon dikonfirmasi reviewer)

1. Middleware **mengembalikan respons** `errorResponse(..., 403, [], 'premium_required')` (pola `CheckRole`), bukan melempar exception.
2. Student **tanpa profil siswa** dianggap non-premium (fail-closed).
3. `StudentResource` menyamarkan `poin` berdasar role pemanggil; bila `PremiumStatus` tidak terpasang pada baris yang dilihat Student, `poin` disamarkan (fail-closed).
4. Saringan ranking memakai **EXISTS berkorelasi** pada `students`, bukan join, supaya jumlah baris dan indeks yang dipakai ranking lama tidak berubah.
5. T dibulatkan ke detik (perubahan kecil pada `PremiumResolver::now()` dari PREM-001; hasil PREM-001 tidak berubah karena nilai `premium_until` selalu detik penuh).
6. Fixture lama dibuat premium lewat **sekolah** (bukan mengubah tiap test) agar perubahan di test lama sekecil mungkin; konsekuensinya semua siswa di test yang memakai `CreatesGamificationFixtures` premium. Test non-premium memakai `PremiumTestHelpers`.
7. Dashboard non-premium **tidak menjalankan query level** (hemat satu query).
8. Batas waktu `middleware` dan `ranking` dihitung terpisah (T dibaca dua kali per request): pada pergantian detik tepat saat kedaluwarsa, pemanggil yang baru lewat bisa tidak muncul di rankingnya sendiri. Dampaknya nol secara praktis; dicatat agar reviewer tidak kaget.

## Keterbatasan yang diterima (DF-11)

Karena `poin_awarded` per entri tetap tampil, Student non-premium dapat menjumlahkannya dari `GET /habits/entries` untuk mendekati total poin. Yang dikunci adalah angka total, level, dan ranking.

## Catatan rilis (masuk FEAT-RELEASE-001)

- Tidak ada migration, env, atau dependensi baru pada FEAT-PREM-002; ia bergantung pada migration `premium_until` (FEAT-PREM-001) yang jalan lebih dulu.
- **Dampak FE:** `GET /gamification/me` dan `GET /rankings/*` kini bisa 403 `premium_required` untuk Student (tampilkan layar terkunci, bukan galat); `poin` dan `gamification_level` bisa `null` pada dashboard dan data siswa sendiri; `is_premium` dari PREM-001 menentukan tampilan. Pemilik menyampaikan ke tim FE.
- Kinerja: saringan ranking menambah subquery per baris kandidat (satu angkatan); terukur +0,3 ms (P1) sampai +15 ms (P3) di SQL pada 1.051 siswa kandidat; rinci dan keputusan AC (7) ada di bagian Hasil uji.

## Untuk reviewer

1. `wherePremium()` dan `evaluate()` adalah dua bentuk satu aturan; `PremiumResolverSqlTest` mengunci kesetaraannya. Mengubah salah satu tanpa yang lain harus membuat test merah.
2. Pastikan tidak ada penyamaran `poin` yang ditambal per endpoint (hanya `DashboardService` dan `StudentResource`).
3. Pastikan route `premium` selalu SESUDAH `role:` pada `gamification/me` dan `rankings/*` (urutan pemeriksaan).
4. Perubahan test lama hanya pada fixture `makeSchool()` dan helper `PremiumTestHelpers::api()`; tidak ada ekspektasi test lama yang diubah.
5. Mohon pendapat atas AC (7): terima, optimasi subquery tak-berkorelasi, atau indeks (lihat Hasil uji).
