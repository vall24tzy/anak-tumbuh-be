# FEAT-PREM-002 — Log

**Status: DONE (13 Des 2026, pemeriksaan akhir pada `28c9516`; rincian di bagian "Pemeriksaan akhir dan keputusan DONE"). Merge BELUM dilakukan.** **Putaran 6 selesai diukur dan dijalankan di lokal Pemilik (PostgreSQL 17.12): opsi C memenuhi aturan penentu pada ketiga tingkat** (lihat bagian "Putaran 6, hasil"). Test: filter `Premium` 76 passed + 1 dilewati (probe), 0 gagal; suite penuh 779 passed + 1 dilewati, 0 gagal; **pembaruan 13 Des 2026 setelah `PremiumBoundaryTest` ditambahkan: filter `Premium` 80 passed + 1 dilewati, suite penuh 783 passed + 1 dilewati, 0 gagal** (lokal Pemilik); **hasil lokal pada `28c9516` (PHP 8.3.30): filter `Premium` 87 passed + 1 dilewati, suite penuh 790 passed + 1 dilewati, 0 gagal, 5.090 assertion**. **Keputusan Pemilik (11 Des 2026): opsi C dipertahankan.** Uji di Preview (ranking dengan data besar, latensi Supabase) tetap dikerjakan di FEAT-TEST-001, dan review pra-merge seluruh cabang di FEAT-REVIEW-001; keduanya bergantung pada PREM-002 DONE, bukan sebaliknya. Review silang Orang 1 atas kode: OK untuk varian EXISTS (riwayat); untuk opsi C lihat tabel review di bagian "Putaran 6, hasil". **Jangan di-merge**: urutan merge yang disepakati FEAT-AUDIT-001, FEAT-SCHOOL-001, FEAT-QR-001, FEAT-PREM-001, baru FEAT-PREM-002; SoT-Amendment-FEAT sudah ditandatangani Pemilik 10 Des 2026 (README Task Board); merge menunggu FEAT-INTEG-001 dan persyaratan formal K2.
**PIC:** Orang 2 · **Reviewer:** Orang 1 · **Cabang:** `feat/prem-002` (dari `feat/prem-001`; PREM-001 belum di-merge, jadi rebase mengikuti urutan merge) · **Dasar:** `SoT-Amendment-FEAT-DF01-DF22.md` (DF-10 s/d DF-15), `API-Contract-v1.3-Addendum-FEAT-Premium.md` bagian 4 dan 6, Matrix v5.4 #75, #76, #77

## Ringkasan

- **Middleware `premium`** (`EnsurePremium`, alias di `bootstrap/app.php`): Student non-premium mendapat **403 `premium_required`** (`message`: "Fitur ini hanya untuk siswa premium.", `details`: `[]`). Dipasang setelah `jwt` dan `role:...`, jadi urutan pemeriksaan: JWT, role, **premium**, baru validasi request. Student non-premium dengan `academic_year_id` salah tetap mendapat `premium_required`. Teacher melewati middleware tanpa perubahan. Status dibaca dari database pada tiap request (bukan dari JWT).
- **`GET /gamification/me`**: `role:student` + `premium`. SA, HM, Teacher tetap 403 `forbidden`.
- **`GET /rankings/rombel`, `GET /rankings/angkatan`**: `role:teacher,student` + `premium`. Untuk pemanggil **Student**, ranking hanya memuat siswa **premium pada T** (`PremiumResolver::wherePremiumInRanking`, opsi C; penyaringan di query sehingga `meta.total` dan pagination mengikuti baris yang tampil). Definisi rombel/angkatan, urutan (`poin DESC, name ASC, id ASC`), dan bentuk baris tidak berubah. Teacher tetap melihat seluruh siswa. Pemanggil premium selalu ikut tampil. Nama siswa non-premium tidak pernah tampil kepada Student mana pun.
- **`poin` dan `gamification_level` menjadi `null`** (key tetap ada) untuk Student non-premium pada `GET /dashboard/student`, `GET /students` (daftar), dan `GET /students/{id}` (sendiri). Penyamaran di **satu tempat**: `DashboardService` untuk dashboard, `StudentResource` untuk dua endpoint siswa (`StudentListResource` mewarisinya). Penentuan berdasarkan **role pemanggil**: SA, HM, Teacher (termasuk lewat `POST/PATCH /students`) selalu melihat `poin`. Status tidak diketahui diperlakukan non-premium (fail-closed).
- **Tidak dikunci (DF-10, DF-11):** `POST /habits/{id}/entries`, `POST /bermasyarakat/entries`, `GET /habits/entries`, `GET /bermasyarakat/entries`, `GET /habits`, `GET /rombels/{id}/habit-guides`; `poin_awarded` per entri tetap tampil. **Poin tetap dihitung** untuk semua siswa (DF-12): `students.poin` dan level naik seperti biasa; hanya tampilan yang dikunci.
- **`PremiumResolver::wherePremium()`** (sejak opsi C **tidak lagi dipakai ranking**; ranking memakai `wherePremiumInRanking()`, lihat bagian Opsi C): varian SQL dari aturan yang SAMA dengan `evaluate()` (EXISTS berkorelasi untuk tingkat sekolah dan kelas, tanpa join tambahan, jadi tidak menggandakan baris; subquery tak-berkorelasi dicoba pada putaran 2 dan tidak dipakai karena tidak lebih cepat, keputusan Pemilik B, lihat bagian AC (7)). Dikunci test kesetaraan terhadap varian PHP (8 kombinasi + kasus tepi). `PremiumResolver::now()` kini membulatkan T ke detik penuh (nilai `premium_until` selalu detik penuh), supaya PHP dan SQL tidak berbeda pada pecahan detik. Tidak ada migration baru.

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

## Test baru (19 pada putaran 1; **20** setelah putaran 2; **26** dengan opsi C (+6 `PremiumRankingPredicateTest`); karena `PremiumResolverSqlTest` +1; 19 berjalan, 1 probe dilewati kecuali `RUN_PERF=1`)

- `PremiumGatingTest` (16): `gamification/me` (premium tiap tingkat, 403 `premium_required` dan bentuk baku, role lain `forbidden`, perubahan berlaku pada token yang sama termasuk kedaluwarsa); ranking (urutan pemeriksaan `premium_required` sebelum validasi, rombel dan angkatan hanya premium, Teacher melihat semua, `meta.total` berbeda, HM/SA 403, premium sendirian satu baris, premium tingkat kelas dan sekolah, paginasi); dashboard `null`; `GET /students` list dan detail (null untuk Student non-premium, tampil untuk SA/HM/Teacher dan Student premium); POST/PATCH siswa tidak disamarkan; `students/{id}/gamification` tidak berubah; alur isi kebiasaan penuh untuk non-premium (`poin_awarded` tampil, `students.poin` naik 70, riwayat, `GET /habits`, panduan 200).
- `PremiumResolverSqlTest` (3): kesetaraan `wherePremium` dan varian PHP (8 kombinasi, tepat T, T+1 detik, kedaluwarsa, tanpa assignment, assignment `ended`, rombel tahun tidak aktif, sekolah lain; **putaran 2:** siswa pindah rombel, assignment aktif di dua tahun ajaran, semua-NULL dengan assignment aktif); nama tabel tidak valid ditolak.
- `RankingPerformanceProbeTest` (1): AC (7), lihat di bawah.

## Hasil uji

Lingkungan: PHP 8.3.30 (ZTS, Windows); PostgreSQL uji lokal port 5434; database uji khusus `anak_tumbuh_feat_prem2` (bukan Supabase); `DB_URL` dan `DB_DIRECT_URL` kosong; tanpa `.env` (label "warning" pada tiap test berasal dari PHP yang mencoba membuka `.env` yang memang tidak ada; yang menentukan adalah 0 failed).

1. **Filter `Premium`, putaran 1:** `3 failed, 67 warnings (533 assertions)`. Tiga test `PremiumGatingTest` gagal karena `poin` terbaca basi (0, 0, dan 35 padahal seharusnya 100, 120, dan 70): helper test memakai instance `User` yang sama berulang kali dengan relasi `student` yang sudah ter-cache, sehingga `poin` yang diubah lewat database atau request lain terbaca basi di proses test yang sama. Di produksi tiap request memuat ulang. Kode aplikasi tidak diubah; helper `PremiumTestHelpers::api()` diperbaiki agar memuat ulang user dari database pada tiap panggilan. (Satu hal belum saya pahami sepenuhnya: iterasi pertama pada test `gamification me student premium dari tiap tingkat` lulus walau penyebab di atas; perbaikan membuat ketiganya konsisten, hasilnya di putaran 2.)
2. **Filter `Premium`, putaran 2 (setelah perbaikan helper):** **70 test, 0 gagal** (`70 warnings (539 assertions)`). Satu dari 70 adalah probe performa yang tubuhnya dilewati tanpa `RUN_PERF=1` (tampil berlabel warning, 0,06 detik).
3. **Suite penuh:** **773 test, 0 gagal** (`768 warnings, 5 passed (4886 assertions)`, 149,04 detik) = dasar 754 + 19 test baru. Semua test lama ikut lulus, termasuk `RankingTest`, `GamificationLevelTest`, `DashboardStudentTest` (bergantung pada perubahan fixture `makeSchool()`), `StudentListQrRegeneratedAtTest`, dan `FrameworkAdvisoryGuardTest`.
3b. **Suite penuh setelah optimasi AC (7) (putaran 2):** **774 test, 0 gagal** (`769 warnings, 5 passed (4891 assertions)`, 136,98 detik) = 773 + 1 test kesetaraan baru; assertion 4886 + 5. Ketiga test `PremiumResolverSqlTest` (termasuk kasus baru siswa pindah rombel, dua tahun ajaran, semua-NULL) lulus atas varian SQL baru. Hasil filter `Premium` khusus putaran ini tidak dikirim terpisah; angka di atas dari suite penuh.
5. **Putaran 3 (varian yang dikirim = EXISTS berkorelasi, setelah keputusan B):** suite penuh **774 test, 0 gagal** (`769 warnings, 5 passed (4891 assertions)`, 145,46 detik). Probe putaran 3 pada data yang sama dengan putaran 2 (11.551 siswa, 330 rombel, 11 sekolah; 1.051 kandidat; 20 pengulangan; PostgreSQL 17.11; `ANALYZE` lebih dulu; hasil varian yang dikirim dan varian subquery identik, assertion probe lulus); median / p95 dalam ms:

   | Skenario | SQL tanpa saringan | SQL dikirim (EXISTS) | tambahan | HTTP Teacher | HTTP Student | tambahan HTTP | Ambang SQL / HTTP |
   |---|---|---|---|---|---|---|---|
   | Tingkat siswa | 4,79 / 6,16 | 14,84 / 15,77 | +10,05 (3,10 kali) | 18,70 / 20,08 | 34,74 / 38,79 | +16,04 | tidak (0,05 ms di atas) / ya |
   | Tingkat kelas | 5,11 / 6,61 | 21,40 / 24,05 | +16,29 (4,19 kali) | 19,63 / 21,26 | 50,74 / 72,52 | +31,11 | tidak / **tidak** |
   | Tingkat sekolah | 5,92 / 7,39 | 7,83 / 9,32 | +1,91 (1,32 kali) | 20,66 / 22,56 | 23,94 / 24,89 | +3,28 | ya / ya |

   Varian subquery tak-berkorelasi (pembanding, SQL): 20,19 / 19,55 / 18,66 ms pada tiga tingkat; kembali tidak lebih baik (konsisten dengan putaran 2).
4. **Probe performa (AC 7), putaran 1 (data kecil, saringan LAMA)**, dijalankan terpisah dengan `RUN_PERF=1`: 3.151 siswa total, 1.051 di sekolah sasaran (30 rombel grade 7), 15 pengulangan, median dalam ms, data sintetis, PostgreSQL lokal. Berkas mentah: `storage/perf-prem-002.txt` (tidak ikut repo).

| Skenario | HTTP Teacher (tanpa saringan) | HTTP Student premium (dengan saringan) | SQL tanpa saringan | SQL dengan saringan |
|---|---|---|---|---|
| P1 semua premium (tingkat sekolah) | 19,15 | 19,59 | 3,77 | 4,10 (+9%) |
| P2 separuh premium (tingkat siswa) | 18,05 | 34,19 | 3,30 | 11,23 (3,4 kali) |
| P3 separuh rombel premium (tingkat kelas) | 18,96 | 49,36 | 3,63 | 18,66 (5,1 kali) |

`EXPLAIN (ANALYZE, BUFFERS)` skenario P3: 2,0 ms tanpa saringan vs 16,4 ms dengan saringan; `shared hit` 4.832 vs 11.133. Penyebabnya klausa tingkat kelas (`EXISTS` berkorelasi): dijalankan **sekali per siswa kandidat** (1.050 kali), tiap kali dengan `Seq Scan` pada `rombels` (75 baris tersaring) dan dievaluasi sebelum top-N sort (semua kandidat angkatan diperiksa). Biayanya sebanding dengan jumlah siswa kandidat (satu angkatan), bukan total siswa di tabel. Klausa tingkat sekolah murah (subplan ter-hash, dijalankan sekali), sehingga P1 hampir tanpa selisih. Rencana eksekusi dasar (tanpa saringan) memakai indeks yang sudah ada (`idx_sca_active_rombel`, `students_pkey`) dan tidak berubah.

**Penilaian AC (7) pada putaran 1:** *diukur dan dilaporkan*: ya. *Tidak lebih lambat secara berarti*: **secara relatif tidak** (SQL 3,4 dan 5,1 kali lebih lambat pada P2 dan P3); secara absolut kecil (tambahan 16 sampai 30 ms HTTP pada 1.051 siswa kandidat). Skala uji kecil, jadi angka produksi belum diketahui.

### Keputusan Pemilik atas AC (7) (5 Des 2026) dan hasil putaran 2

**Opsi 2 dipilih; Opsi 1 (terima apa adanya) dan Opsi 3 (indeks baru) tidak dipakai.** Dikerjakan satu putaran dan diukur ulang. Alasan: akar masalahnya klausa tingkat kelas yang dijalankan sekali per siswa kandidat; subquery tak-berkorelasi dijalankan sekali; aturan premium tidak berubah dan dijaga test kesetaraan; indeks tidak mengatasi pengulangan subquery (indeks parsial assignment aktif sudah ada). Pengukuran putaran 1 di data kecil tidak mewakili produksi (tabel `rombels` kecil membuat planner memilih seq scan; pada tabel lebih besar planner bisa memilih indeks), sehingga diukur ulang dengan data lebih realistis.

**Ambang penerimaan AC (7)**, untuk 1.051 kandidat pada ketiga tingkat: terpenuhi bila saringan menambah **paling banyak 10 ms SQL atau paling banyak 2 kali angka dasar**, dan **paling banyak 20 ms HTTP end-to-end**. Bila setelah satu putaran optimasi masih di atas ambang tetapi total HTTP tetap di bawah 50 ms: **tidak dioptimalkan lagi**; angkanya ditulis sebagai keputusan yang perlu disahkan Pemilik. Pengukuran di Preview (latensi Supabase sebenarnya) dikerjakan terpisah di FEAT-TEST-001 dan bukan syarat merge FEAT-PREM-002.

**Yang dikerjakan (putaran 2):** `PremiumResolver::wherePremium()`: klausa tingkat kelas menjadi `students.id IN (SELECT sca.student_id FROM student_class_assignments sca JOIN rombels (premium aktif) JOIN academic_years (aktif) JOIN students (sekolah sama dengan tahun ajaran) WHERE sca.status = 'active')`; klausa sekolah juga menjadi `students.school_id IN (SELECT ...)`; klausa tingkat siswa tidak berubah; aturannya tidak berubah. `PremiumResolverSqlTest` tetap mengunci kesetaraan atas varian baru: 8 kombinasi tiga tingkat, tepat sama dengan T (tidak aktif), T+1 detik, kedaluwarsa, NULL, siswa tanpa assignment aktif, assignment `ended`, rombel tahun ajaran bukan aktif, sekolah lain, dan (baru) **siswa pindah rombel**, assignment aktif di dua tahun ajaran, dan semua-NULL dengan assignment aktif.

### Probe putaran 2 (protokol Pemilik), hasil

Istilah pada tabel dan temuan di bawah: **LAMA = EXISTS berkorelasi (varian yang akhirnya dikirim)**; **BARU = subquery tak-berkorelasi (dicoba pada putaran 2, tidak dipakai)**.

PostgreSQL 17.11 (x86_64-windows, lokal). Data sintetis: 11.551 siswa, 330 rombel, 11 sekolah; angkatan sasaran 1.051 kandidat (30 rombel grade 7); `ANALYZE` dijalankan lebih dulu; 20 pengulangan; **median / p95** dalam ms. Hasil saringan lama dan baru **identik** pada data ini (assertion probe lulus).

| Skenario | SQL tanpa saringan | SQL LAMA | SQL BARU | tambahan BARU | HTTP Teacher | HTTP Student (BARU) | tambahan HTTP | Ambang SQL / HTTP |
|---|---|---|---|---|---|---|---|---|
| Tingkat siswa | 4,83 / 6,37 | 14,29 / 15,50 | 17,98 / 19,26 | +13,15 (3,72 kali) | 37,44 / 43,58 | 44,38 / 52,36 | +6,94 | tidak / ya |
| Tingkat kelas | 5,32 / 5,80 | 20,73 / 22,56 | 19,35 / 20,61 | +14,03 (3,64 kali) | 28,44 / 34,77 | 45,67 / 48,82 | +17,23 | tidak / ya |
| Tingkat sekolah | 5,86 / 7,25 | 8,70 / 9,20 | 19,10 / 19,89 | +13,24 (3,26 kali) | 25,66 / 30,98 | 44,54 / 47,36 | +18,88 | tidak / ya |

Ambang Pemilik: SQL maksimal +10 ms atau 2 kali angka dasar; HTTP maksimal +20 ms. **Verdict probe: di atas ambang pada SQL, tetapi HTTP Student < 50 ms pada semua tingkat, jadi tidak dioptimalkan lagi (aturan Pemilik); angka ini perlu disahkan Pemilik.**

**Temuan yang perlu diketahui sebelum mengesahkan:**

1. **Varian BARU tidak lebih cepat daripada varian LAMA.** Pada tingkat kelas hanya sedikit membaik (20,73 menjadi 19,35 ms, sekitar 7%); pada tingkat siswa lebih lambat (14,29 menjadi 17,98 ms); pada tingkat sekolah jauh lebih lambat (8,70 menjadi 19,10 ms). Terhadap ambang SQL, varian LAMA memenuhi tingkat siswa (+9,46 ms) dan tingkat sekolah (+2,84 ms) dan gagal hanya di tingkat kelas (+15,41 ms; 3,90 kali); varian BARU gagal di ketiganya.
2. **Penyebab (dari `EXPLAIN`):** pada varian BARU planner memeriksa **seluruh tabel `students`** (`Seq Scan`, 11.551 baris, filter `OR` dengan dua subplan ter-hash) lalu menggabungkannya dengan 1.051 kandidat, dan subplan kelas membangun himpunan 2.626 siswa premium dari **seluruh** assignment aktif (11.551 baris). Biayanya sebanding dengan ukuran tabel (waktu eksekusi 19,8 ms; `shared hit` 627), bukan dengan jumlah kandidat. Varian LAMA memeriksa per kandidat lewat indeks (1.050 kali; waktu 19,4 ms; `shared hit` 13.236). Perkiraan planner pada varian BARU juga meleset (8.926 baris diperkirakan vs 4.222 sebenarnya). `OR` antar-subquery mencegah planner mengubahnya menjadi semi-join.
3. **Kesimpulan yang belum terukur (inferensi dari bentuk rencana, bukan pengukuran):** biaya varian BARU kemungkinan naik seiring jumlah siswa seluruh sistem, sedangkan varian LAMA naik seiring jumlah kandidat (satu angkatan). Pada data produksi yang jauh lebih besar dari 11.551 siswa varian BARU bisa lebih lambat. Perlu diukur bila dipilih.
4. **HTTP:** baseline Teacher berbeda antar skenario (37,4, 28,4, 25,7 ms) padahal pekerjaannya sama; skenario pertama kemungkinan terinflasi oleh pemanasan, sehingga tambahan HTTP tingkat siswa (+6,94) tampak lebih baik daripada kenyataannya. HTTP Student konsisten 44,4 sampai 45,7 ms; tambahan sebenarnya kemungkinan sekitar +17 sampai +19 ms di ketiga tingkat (mendekati batas +20 ms). HTTP varian LAMA **tidak diukur**.

**Keputusan Pemilik atas hasil putaran 2 (5 Des 2026): B, kembali ke varian EXISTS berkorelasi.** Alasan (dari data di atas): varian subquery tidak memberi keuntungan terukur (lebih lambat di dua dari tiga tingkat, hanya sekitar 7% lebih cepat di tingkat kelas) dan menambah risiko skala (biaya mengikuti ukuran tabel `students`); varian EXISTS memenuhi ambang SQL di tingkat siswa (+9,46 ms) dan tingkat sekolah (+2,84 ms) dan gagal hanya di tingkat kelas (+15,41 ms; 3,90 kali). Ini bukan putaran optimasi tambahan: hanya memilih di antara dua varian yang sudah ditulis dan diukur. **Aturan Pemilik berlaku:** bila varian yang dikirim masih di atas ambang tetapi HTTP Student < 50 ms, tidak dioptimalkan lagi dan angkanya ditulis sebagai keputusan yang perlu disahkan Pemilik.

**Perubahan kode (B):** `PremiumResolver::wherePremium()` kembali ke EXISTS berkorelasi (komentar di kode menjelaskan alasannya); `PremiumResolverSqlTest` tidak berubah dan tetap mengunci kesetaraan SQL dan PHP (3 test); `RankingPerformanceProbeTest` kini mengukur varian yang dikirim terhadap varian subquery (pembanding) dan menjalankan assertion bahwa hasilnya identik.

### Hasil putaran 3 dan keputusan yang diminta

**Verdict probe:** di atas ambang dan HTTP Student >= 50 ms pada tingkat kelas. Aturan Pemilik untuk berhenti mengoptimalkan mensyaratkan HTTP Student < 50 ms pada semua tingkat; syarat itu **tidak terpenuhi** (median 50,74 ms), jadi hasil ini dilaporkan ke Pemilik, bukan otomatis disahkan.

Pembacaan angka:

1. **Tingkat sekolah:** ambang SQL dan HTTP terpenuhi (+1,91 ms; +3,28 ms).
2. **Tingkat siswa:** SQL +10,05 ms (batas +10 ms; juga 3,1 kali, di atas 2 kali), HTTP +16,04 ms terpenuhi; HTTP Student 34,74 ms.
3. **Tingkat kelas:** SQL +16,29 ms (4,19 kali) dan HTTP +31,11 ms, keduanya di atas ambang; HTTP Student 50,74 ms. **Catatan kemungkinan derau pengukuran (tidak terverifikasi):** p95 HTTP Student pada tingkat ini 72,52 ms, jauh di atas p95 tingkat lain (24,9 dan 38,8 ms), dan selisih HTTP dikurangi selisih SQL pada tingkat kelas (sekitar 14,8 ms) jauh lebih besar daripada tingkat lain (sekitar 6,0 dan 1,4 ms) walau pekerjaan HTTP lain sama. Rencana eksekusi SQL stabil: 22,1 ms eksekusi, 13.236 `shared hit` vs 5.883 dasar, dengan subplan kelas dijalankan 1.050 kali (sekali per kandidat).
4. **Skala (inferensi dari bentuk rencana, tidak diukur):** tambahan tingkat kelas sekitar 15 mikrodetik per kandidat (16,29 ms dibagi 1.051); untuk satu angkatan yang lebih kecil, misalnya 300 kandidat, tambahan SQL diperkirakan sekitar 4 sampai 5 ms. Pengukuran di Preview dengan latensi Supabase nyata dikerjakan di FEAT-TEST-001 dan bukan syarat merge.

**Keputusan Pemilik: opsi 2 dipilih (5 Des 2026), lihat "Putaran 4" di bawah.** Pilihan yang diajukan:

- **1. Sahkan apa adanya sebagai pengecualian tercatat.** Rasional: tambahan absolut kecil dan berbanding lurus dengan jumlah kandidat (bukan ukuran tabel); Preview di FEAT-TEST-001 menjadi ukuran yang sebenarnya; tidak menambah bentuk baru aturan premium. Risiko: tingkat kelas melewati ambang +20 ms HTTP dan garis 50 ms pada 1.051 kandidat di mesin lokal. **Rekomendasi saya.**
- **2. Ukur ulang tingkat kelas tanpa mengubah kode** (mis. tiga putaran probe, memakai median dari tiga median yang ditetapkan sebelum mengukur), untuk memastikan 50,74 ms bukan pencilan, lalu sahkan atau lanjut ke 3. Risiko: mengulang sampai lolos bias; karena itu aturan penentu harus tetap sebelum mengukur.
- **3. Satu putaran optimasi lain** (melampaui aturan satu putaran; perlu persetujuan eksplisit): untuk ranking, predikat tingkat kelas memakai kolom `rombels.premium_until` pada baris yang sudah di-join (baris ranking Student adalah assignment aktif pada rombel tahun ajaran aktif sekolah itu), tanpa subquery; diperkirakan menghilangkan biaya per-kandidat tingkat kelas dan sebagian tingkat siswa (tidak terukur). Biayanya: **bentuk ketiga** aturan premium (di samping `evaluate()` dan `wherePremium()`) yang harus dijaga test kesetaraan dalam konteks ranking, bertentangan dengan prinsip aturan tunggal. Belum dikerjakan.

### Putaran 4 (keputusan Pemilik: opsi 2), aturan penentu ditetapkan SEBELUM mengukur

**Tujuan:** memastikan HTTP Student 50,74 ms pada tingkat kelas (putaran 3) bukan pencilan. Kode tidak diubah.

**Prosedur:** probe dijalankan **tiga kali terpisah** (proses dan data sintetis baru pada tiap putaran), hanya tingkat kelas (`PERF_SCENARIOS=kelas`), hasil masing-masing ke `storage/perf-prem-002-r4a.txt`, `-r4b.txt`, `-r4c.txt`; mesin dalam keadaan lengkap sama (tidak ada aplikasi berat lain yang berjalan, tanpa mengubah apa pun di antara putaran). Semua tiga hasil dilaporkan; **tidak ada putaran yang dibuang dan tidak ada putaran keempat**.

**Statistik penentu:** dari tiap putaran diambil median HTTP Student (S1, S2, S3), median HTTP Teacher (T1, T2, T3), median SQL tanpa saringan (N1, N2, N3) dan median SQL dikirim (D1, D2, D3).
- **S\*** = median dari (S1, S2, S3).
- **tambahan HTTP\*** = median dari (S1-T1, S2-T2, S3-T3).
- **tambahan SQL\*** = median dari (D1-N1, D2-N2, D3-N3).

**Aturan keputusan:**
- **Bila S\* < 50 ms:** syarat Pemilik "HTTP Student < 50 ms pada semua tingkat" terpenuhi (tingkat siswa 34,74 ms dan tingkat sekolah 23,94 ms dari putaran 3; tingkat kelas = S\*). Maka sesuai aturan Pemilik tidak dioptimalkan lagi dan angka tingkat kelas ditulis sebagai **pengecualian tercatat yang perlu disahkan Pemilik** (SQL di atas ambang; HTTP di bawah 50 ms; tambahan HTTP\* dan SQL\* dilaporkan apa adanya).
- **Bila S\* >= 50 ms:** dilaporkan ke Pemilik untuk memilih antara opsi 1 (sahkan apa adanya sebagai pengecualian tercatat) dan opsi 3 (satu putaran optimasi lain, lihat di atas). Pengukuran ulang tidak dilanjutkan.

Nilai putaran 3 (50,74 ms; tambahan +31,11 ms) tetap tercatat sebagai data historis dan **tidak** ikut dalam statistik penentu.

### Putaran 4, hasil

Tiga putaran terpisah (proses dan data baru tiap putaran), hanya tingkat kelas, 11.551 siswa, 330 rombel, 1.051 kandidat, 20 pengulangan, PostgreSQL 17.11; median / p95 dalam ms. Semua tiga hasil dilaporkan, tidak ada yang dibuang.

| Putaran | HTTP Student (median / p95) | HTTP Teacher | SQL tanpa saringan | SQL dikirim | tambahan HTTP | tambahan SQL |
|---|---|---|---|---|---|---|
| 4a | 48,38 / 67,38 | 18,51 | 4,48 | 16,57 | +29,87 | +12,09 (3,70 kali) |
| 4b | 45,75 / 51,68 | 17,98 | 4,59 | 20,54 | +27,77 | +15,95 (4,47 kali) |
| 4c | 58,69 / 80,91 | 18,72 | 5,68 | 17,55 | +39,97 | +11,87 (3,09 kali) |
| **Penentu** | **S\* = 48,38** | | | | **+29,87** | **+12,09** |

**Penerapan aturan yang ditetapkan sebelum mengukur:** S\* = median(48,38; 45,75; 58,69) = **48,38 ms < 50 ms**. Dengan tingkat siswa 34,74 ms dan tingkat sekolah 23,94 ms (putaran 3), syarat Pemilik "HTTP Student < 50 ms pada semua tingkat" **terpenuhi**; sesuai aturan, **tidak dioptimalkan lagi**, dan angka tingkat kelas ditulis sebagai pengecualian tercatat untuk disahkan Pemilik.

**Terhadap ambang AC (7), tingkat kelas:** SQL tidak terpenuhi di ketiga putaran (tambahan +11,87 sampai +15,95 ms; 3,1 sampai 4,5 kali); tambahan HTTP tidak terpenuhi di ketiga putaran (+27,77 sampai +39,97 ms; ambang +20 ms). Hanya syarat "HTTP Student < 50 ms" yang terpenuhi, dan tipis (1,62 ms di bawah 50).

**Catatan kejujuran angka:**
- Sebaran besar: median HTTP Student tingkat kelas pada empat pengukuran (putaran 3 dan 4a, 4b, 4c) adalah 50,74; 48,38; 45,75; 58,69 ms; p95 antara 51,68 dan 80,91 ms. Satu dari tiga putaran penentu (4c) di atas 50 ms. Angka 50,74 ms pada putaran 3 ternyata bukan pencilan tunggal.
- Rencana SQL stabil di ketiga putaran: eksekusi varian yang dikirim 23,9; 19,1; 16,3 ms; `shared hit` 11.660 vs 4.307 tanpa saringan; subplan kelas dijalankan 1.050 kali. Varian subquery pembanding 18,3; 13,7; 16,1 ms (tetap tidak lebih baik).
- **Penjelasan tambahan HTTP yang lebih besar daripada tambahan SQL (inferensi, tidak diukur):** probe mengukur query halaman (`LIMIT 100`) saja, sedangkan endpoint memakai `paginate()` yang juga menjalankan **query hitung total** dengan klausa saringan yang sama, sehingga subplan kelas dijalankan dua kali per permintaan. Tambahan HTTP (27,8 sampai 40,0 ms) kira-kira dua kali tambahan SQL (11,9 sampai 16,0 ms) ditambah sekitar 3 ms (middleware `premium`); angkanya sejalan tetapi berderau, dan hipotesis ini belum diuji dengan mengukur query hitung secara terpisah.
- Pada tingkat sekolah saringan murah (+1,91 ms SQL; +3,28 ms HTTP) dan tingkat siswa HTTP +16,04 ms (putaran 3).

**Pengesahan Pemilik atas pengecualian tercatat (tingkat kelas; SQL +12,09 ms dan tambahan HTTP +29,87 ms di atas ambang; HTTP Student 48,38 ms): DISAHKAN, 5 Des 2026.** Pengukuran di Preview (latensi Supabase nyata) dikerjakan terpisah di FEAT-TEST-001 dan bukan syarat merge. Opsi 3 (predikat khusus ranking memakai `rombels.premium_until` yang sudah di-join; juga menghapus pembayaran ganda pada query hitung) **tidak dikerjakan** (Pemilik mengesahkan tanpa optimasi lanjutan); dapat dibuka kembali bila angka Preview di FEAT-TEST-001 buruk.

### Putaran 5 (protokol reviewer), aturan penentu ditetapkan SEBELUM mengukur

**Alasan:** Orang 1 menunjukkan bahwa 330 rombel tidak mewakili produksi, karena tabel `rombels` produksi berisi seluruh rombel semua sekolah dan biaya saringan bisa bergantung pada ukuran tabel itu.

**Data:** minimal **3.000 rombel dari banyak sekolah** dan minimal **10.000 siswa**; bawaan probe: 100 sekolah lain x 30 rombel x 4 siswa (3.000 rombel, 12.000 siswa) ditambah sekolah sasaran (30 rombel grade 7; **satu angkatan 1.051 kandidat**) dengan sebaran premium di sekolah lain (sekolah ke-1 premium tingkat sekolah; tiap rombel ke-5 premium tingkat kelas; tiap siswa ke-10 premium tingkat siswa). Probe mencetak apakah protokol terpenuhi.

**Prosedur:** `ANALYZE` lebih dulu; 20 pengulangan per varian dengan **median dan p95**; varian: tanpa saringan, **EXISTS berkorelasi (sebelum; varian yang dikirim)** dan **subquery tak-berkorelasi (sesudah)**, pada ketiga tingkat; SQL dan HTTP end-to-end; `EXPLAIN (ANALYZE, BUFFERS)` tingkat kelas untuk ketiganya; versi PostgreSQL dicatat. Probe dijalankan **tiga kali terpisah** (proses dan data baru), hasil ke `storage/perf-prem-002-r5a.txt`, `-r5b.txt`, `-r5c.txt`, mesin dalam keadaan sama; tidak ada putaran yang dibuang dan tidak ada putaran keempat. `PremiumResolverSqlTest` tetap hijau atas kedua varian (varian SQL yang dikirim diuji langsung; varian subquery diuji hasilnya identik oleh assertion probe pada data berskala).

**Statistik penentu** (per tingkat L: siswa, kelas, sekolah; median dari tiga putaran): **E\*** = SQL EXISTS dikurangi SQL tanpa saringan; **Q\*** = SQL subquery dikurangi SQL tanpa saringan; **S\*** = HTTP Student; **H\*** = HTTP Student dikurangi HTTP Teacher.

**Aturan keputusan:**
1. **Varian mana yang dikirim:** EXISTS (keputusan B) tetap dikirim bila pada tingkat kelas Q\* > 0,8 x E\* (subquery tidak lebih murah dengan selisih minimal 20%). Bila Q\* <= 0,8 x E\* pada tingkat kelas, kekhawatiran reviewer terbukti dan hasilnya **dilaporkan ke Pemilik untuk memutuskan peralihan ke subquery** (perubahan kode kecil yang dijaga `PremiumResolverSqlTest`; saya tidak beralih sendiri).
2. **Ambang AC (7) untuk varian yang dikirim, per tingkat:** SQL (E\* paling banyak +10 ms atau 2 kali angka dasar), HTTP (H\* paling banyak +20 ms), dan syarat berhenti (S\* < 50 ms di semua tingkat). Dilaporkan apa adanya.
3. **Pengesahan pengecualian tercatat (putaran 4)** tetap berlaku bila S\* < 50 ms pada ketiga tingkat; bila S\* >= 50 ms pada sedikitnya satu tingkat, dilaporkan ke Pemilik (opsi 1 atau opsi 3 seperti sebelumnya).

### Putaran 5, hasil

Tiga putaran terpisah (proses dan data baru tiap putaran), PostgreSQL 17.11, protokol reviewer **terpenuhi** (13.051 siswa, 3.030 rombel, 101 sekolah; angkatan sasaran 1.051 kandidat; 20 pengulangan; `ANALYZE` lebih dulu). Median / p95 dalam ms; semua tiga hasil dilaporkan, hasil varian EXISTS dan subquery identik pada data berskala (assertion probe lulus).

**Tingkat siswa** (separuh siswa sasaran premium)

| Putaran | SQL tanpa saringan | SQL EXISTS (dikirim) | SQL subquery | HTTP Teacher | HTTP Student |
|---|---|---|---|---|---|
| 5a | 8,46 / 9,24 | 28,40 / 29,51 | 25,98 / 27,37 | 19,91 / 24,20 | 79,70 / 88,51 |
| 5b | 4,83 / 6,10 | 23,98 / 26,60 | 22,40 / 25,26 | 19,64 / 21,07 | 54,01 / 68,88 |
| 5c | 4,78 / 6,07 | 23,50 / 25,52 | 21,62 / 23,01 | 18,80 / 21,13 | 52,14 / 55,53 |
| **Penentu** | | **E\* = +19,15 (4,96 kali)** | **Q\* = +17,52** | | **S\* = 54,01; H\* = +34,37** |

**Tingkat kelas** (separuh rombel sasaran premium)

| Putaran | SQL tanpa saringan | SQL EXISTS (dikirim) | SQL subquery | HTTP Teacher | HTTP Student |
|---|---|---|---|---|---|
| 5a | 5,36 / 7,18 | 30,77 / 32,99 | 20,20 / 25,09 | 19,75 / 40,81 | 62,71 / 69,78 |
| 5b | 4,91 / 5,84 | 30,93 / 34,66 | 22,32 / 23,50 | 19,94 / 21,34 | 66,91 / 70,87 |
| 5c | 7,11 / 7,49 | 30,52 / 32,50 | 23,50 / 25,32 | 20,35 / 22,22 | 69,86 / 88,75 |
| **Penentu** | | **E\* = +25,41 (5,74 kali)** | **Q\* = +16,39** | | **S\* = 66,91; H\* = +46,97** |

**Tingkat sekolah** (sekolah sasaran premium)

| Putaran | SQL tanpa saringan | SQL EXISTS (dikirim) | SQL subquery | HTTP Teacher | HTTP Student |
|---|---|---|---|---|---|
| 5a | 6,13 / 7,22 | 8,18 / 9,63 | 21,90 / 23,90 | 20,36 / 22,16 | 24,00 / 26,18 |
| 5b | 8,52 / 14,35 | 8,90 / 10,00 | 24,85 / 26,30 | 20,94 / 22,71 | 23,70 / 28,98 |
| 5c | 5,67 / 7,12 | 8,56 / 10,23 | 23,43 / 32,12 | 29,19 / 39,43 | 23,68 / 25,62 |
| **Penentu** | | **E\* = +2,05 (1,40 kali)** | **Q\* = +16,33** | | **S\* = 23,70; H\* = +2,76** |

**Penerapan aturan yang ditetapkan sebelum mengukur:**

1. **Varian mana yang dikirim:** tingkat kelas Q\* = 16,39 dan E\* = 25,41, sehingga **Q\* = 0,65 x E\* (<= 0,8 x E\*)**: subquery lebih murah di atas 20% di tingkat kelas, **kekhawatiran reviewer terbukti** dan dilaporkan ke Pemilik untuk memutuskan peralihan. Saya tidak beralih sendiri.
2. **Ambang AC (7) untuk varian yang dikirim (EXISTS):** tingkat sekolah **terpenuhi** (SQL +2,05 ms; HTTP +2,76 ms; S\* 23,70 ms). Tingkat siswa **gagal** (SQL +19,15 ms; HTTP +34,37 ms; S\* 54,01 ms >= 50). Tingkat kelas **gagal** (SQL +25,41 ms; HTTP +46,97 ms; S\* 66,91 ms >= 50).
3. **Pengesahan pengecualian tercatat (putaran 4): tidak berlaku lagi**, karena syaratnya (S\* < 50 ms pada ketiga tingkat) tidak terpenuhi pada dua tingkat. Dilaporkan ke Pemilik.

**Temuan:**

- **Reviewer benar bahwa biaya EXISTS ikut ukuran tabel.** Pada 3.030 rombel tambahan SQL tingkat kelas +25,41 ms (330 rombel: +12,09 sampai +15,95 ms); `shared hit` 15.334 (sebelumnya 11.660). Pada rencana eksekusi subplan kelas memindai tabel `academic_years` secara berurutan (`Seq Scan`, 50 baris tersaring) sekali per kandidat (1.050 kali; 2.100 `shared hit` hanya untuk itu); biayanya naik dengan jumlah baris `academic_years` (jumlah sekolah). Planner mungkin memilih indeks pada tabel yang jauh lebih besar; itu tidak diukur.
- **Subquery tidak menyelesaikannya:** biayanya hampir datar sekitar +16 sampai +18 ms di ketiga tingkat (memindai seluruh `students`, 13.051 baris, dan membangun himpunan premium dari seluruh assignment aktif; tumbuh dengan ukuran tabel, bukan dengan kandidat). Lebih murah daripada EXISTS di tingkat kelas (-35%) dan tipis di tingkat siswa (-9%), tetapi **8 kali lebih mahal di tingkat sekolah** (+16,33 vs +2,05 ms), tempat EXISTS hampir gratis. Dengan HTTP sekitar dua kali SQL (lihat di bawah), perkiraan S di tingkat kelas dengan subquery sekitar 20 + 2 x 16 = 52 ms (inferensi): masih tidak di bawah 50 ms secara meyakinkan.
- **HTTP kira-kira dua kali tambahan SQL**, konsisten di tiga tingkat dan tiga putaran (H\*/E\*: 1,79 siswa; 1,85 kelas; 1,35 sekolah), sesuai dugaan putaran 4 bahwa `paginate()` menjalankan saringan dua kali (query halaman dan query hitung total). Masih inferensi (query hitung belum diukur terpisah), tetapi kini didukung enam pasangan data.
- Sebaran: putaran 5a tingkat siswa HTTP Student 79,70 ms jauh di atas dua putaran lain (54,01; 52,14); median penentu tetap 54,01 ms.

**Keputusan yang diminta dari Pemilik:**

- **A. Sahkan varian EXISTS apa adanya sebagai pengecualian** pada tingkat siswa dan kelas (S\* 54,01 dan 66,91 ms). Tidak ada perubahan kode. Ini mengubah pengesahan putaran 4 (yang bersyarat S\* < 50 ms) dan melanggar aturan 50 ms; hanya dapat dilakukan dengan keputusan eksplisit Pemilik.
- **B. Beralih ke subquery** (hasil aturan 1). Perubahan kecil dan dijaga `PremiumResolverSqlTest`. Memperbaiki tingkat kelas sebesar 35%, tidak menyelesaikan ambang (perkiraan S sekitar 52 ms), dan memperburuk tingkat sekolah 8 kali; biaya naik dengan ukuran tabel `students`.
- **C. Predikat khusus ranking tanpa subquery per kandidat (opsi 3 lama).** Untuk baris ranking Student, baris yang sudah di-join adalah assignment aktif pada rombel tahun ajaran aktif sekolah siswa (invarian query ranking), jadi tingkat kelas cukup `rombels.premium_until > T` pada kolom yang sudah ada, tingkat siswa `students.premium_until > T`, dan tingkat sekolah `students.school_id IN (subquery sekolah premium; ter-hash, dijalankan sekali)`. Perkiraan (belum diukur): biaya turun mendekati angka dasar di ketiga tingkat, juga untuk query hitung total, sehingga ambang dapat terpenuhi. Harganya: **bentuk ketiga** aturan premium (di samping `evaluate()` dan `wherePremium()`) yang bergantung pada invarian query ranking, dijaga test kesetaraan dalam konteks ranking (ranking Student dibandingkan dengan `PremiumResolver::statusForStudents` pada kombinasi tiga tingkat, tepat T, rombel tahun nonaktif, pindah rombel); perlu persetujuan eksplisit (melampaui aturan satu putaran) dan satu putaran pengukuran baru dengan aturan penentu yang ditetapkan sebelumnya. **Rekomendasi saya: C**, karena hanya C yang secara masuk akal memenuhi ambang pada protokol reviewer, dan karena tabel produksi akan lebih besar daripada data uji.

### Opsi C (keputusan Pemilik, 5 Des 2026): rencana, implementasi, dan aturan penentu putaran 6

**Keputusan Pemilik:** mencoba opsi C dahulu, dengan batasan: tidak mengubah `evaluate()` dan `wherePremium()` di luar kebutuhan; tidak mengubah aturan bisnis premium; tidak mengubah protokol atau ambang pengukuran; tidak menganggap C berhasil sebelum hasil membuktikannya; tidak langsung beralih ke opsi A tanpa melapor dan meminta konfirmasi; tidak merge, deploy, menandatangani, atau menyatakan PREM-002 selesai. Keputusan final antara C dan A tetap pada Pemilik.

**Bagian kode yang diubah:**

1. `app/Services/Premium/PremiumResolver.php`: **method baru** `wherePremiumInRanking($query, $schoolId, $academicYearId, ...)`. `evaluate()` dan `wherePremium()` **tidak diubah**.
2. `app/Services/Gamification/RankingService.php`: `resolveOwnRombel()` kini juga mengisi parameter keluaran opsional `$scope` (sekolah Student dan Academic Year aktif sekolah itu; tanpa query tambahan); `rombel()` dan `angkatan()` meneruskannya ke `baseQuery($scope)`; untuk pemanggil Student `baseQuery` memakai `wherePremiumInRanking` menggantikan `wherePremium`; tanpa scope, Student tidak melihat baris apa pun (fail-closed). Teacher tidak berubah (tanpa saringan).
3. `tests/Feature/Premium/PremiumRankingPredicateTest.php` (baru, 6 test) dan `tests/Feature/Premium/RankingPerformanceProbeTest.php` (mengukur C terhadap EXISTS dan subquery).

**Isi predikat C** (aturan premium yang sama, bentuk khusus ranking):

```
students.premium_until > T
OR students.school_id IN (SELECT id FROM schools WHERE premium_until > T)          -- dijalankan sekali
OR ( students.school_id = :sekolah AND student_class_assignments.status = 'active'
     AND student_class_assignments.academic_year_id = :tahun_aktif AND rombels.premium_until > T )
```

Klausa kelas memakai kolom `rombels` dari baris yang **sudah di-join** pada query ranking, sehingga tidak ada subquery per kandidat (baik pada query halaman maupun query hitung total dari `paginate()`). **Mengapa setara dengan aturan:** baris ranking adalah satu assignment; bila `status = active` dan `academic_year_id` = Academic Year aktif sekolah siswa (parameter dari resolver yang sama dengan `resolveOwnRombel`), baris itu adalah satu-satunya assignment aktif siswa pada tahun ajaran aktif (indeks unik parsial), yaitu persis assignment yang dipakai aturan; rombelnya adalah rombel baris itu. Tidak ada asumsi lain tentang data. T dibulatkan ke detik penuh dan perbandingan `>` strict, sama dengan `wherePremium()`.

**Test kesetaraan (`PremiumRankingPredicateTest`):** (1) 8 kombinasi siswa x rombel x sekolah; (2) batas tepat T (tidak aktif) dan T + 1 detik (aktif) pada tingkat siswa, kelas, dan sekolah; (3) rombel dari tahun ajaran tidak aktif (siswa dengan assignment aktif di dua tahun ajaran); (4) siswa pindah rombel (assignment `ended` di rombel premium, aktif di non-premium, dan sebaliknya); pada keempatnya hasil **predikat C = `wherePremium()` (EXISTS) = aturan PHP `statusForStudents`** pada himpunan kandidat yang sama; (5) endpoint ranking sungguhan: ranking Student sama dengan ranking Teacher yang disaring `statusForStudents`, pada endpoint rombel dan angkatan, termasuk `meta.total` dan kasus batas T, pindah rombel, dan tahun lama; (6) tingkat kelas dan sekolah membuka baris yang sesuai. `PremiumGatingTest` (ranking Student hanya premium) tetap berlaku atas predikat C. **Belum dijalankan.**

**Aturan penentu putaran 6 (ditetapkan SEBELUM mengukur; protokol dan ambang TIDAK diubah):**

- **Protokol:** sama dengan putaran 5: tiga putaran terpisah (`PERF_OUT=perf-prem-002-r6a.txt`, `-r6b.txt`, `-r6c.txt`), semua tingkat, 3.030 rombel, 13.051 siswa, angkatan 1.051 kandidat, `ANALYZE`, 20 pengulangan, median dan p95, SQL dan HTTP, `EXPLAIN` tingkat kelas untuk C, EXISTS, dan subquery.
- **Statistik penentu** (median dari tiga putaran, per tingkat): **C\*** = SQL C dikurangi SQL tanpa saringan; **E\*** (EXISTS) dan **Q\*** (subquery) sebagai pembanding; **S\*** = HTTP Student; **H\*** = HTTP Student dikurangi HTTP Teacher.
- **C berhasil** bila pada ketiga tingkat: C\* paling banyak +10 ms atau 2 kali angka dasar, H\* paling banyak +20 ms, dan S\* < 50 ms. Hasilnya dilaporkan; keputusan final tetap Pemilik.
- **Kegagalan kecil** (definisi ditetapkan sebelum mengukur): ada ambang yang gagal tetapi pada semua tingkat C\* <= +15 ms atau <= 3 kali dasar, H\* <= +30 ms, S\* < 60 ms, **dan** penyebabnya jelas dari `EXPLAIN`. Maka boleh **satu perbaikan terbatas pada implementasi C**, dengan alasan teknis tertulis, tanpa optimasi atau perubahan arsitektur lain; lalu uji ulang yang relevan (test dan satu pengukuran tiga putaran) dan laporan hasil sebenarnya.
- **Kegagalan signifikan** (di luar batas kecil, penyebab tidak jelas, atau butuh perubahan yang kompleks): **hentikan eksperimen C** dan kembalikan rekomendasi kepada Pemilik untuk beralih ke opsi A (EXISTS); **tidak beralih sendiri** dan tidak mencoba optimasi lain.

Hasil putaran 6: lihat bagian "Putaran 6, hasil" di bawah. Batas kecil dan signifikan di atas adalah definisi saya yang ditetapkan sebelum mengukur; Pemilik dapat mengubahnya **sebelum** pengukuran, bukan sesudahnya.

### Putaran 6, hasil

Tiga putaran terpisah (`perf-prem-002-r6a.txt`, `-r6b.txt`, `-r6c.txt`), protokol dan ambang tidak diubah, tidak ada putaran yang dibuang atau diulang. Lingkungan: PostgreSQL 17.12 (x86_64-windows, lokal); data 13.051 siswa, 3.030 rombel, 101 sekolah; angkatan sasaran 1.051 kandidat (30 rombel grade 7); 20 pengulangan. **Catatan:** komputer dan versi PostgreSQL berbeda dari putaran 5 (17.11), dan mesin ini lebih cepat; angka absolut putaran 5 dan 6 **tidak boleh dibandingkan langsung**. Yang sah dibandingkan hanya C, EXISTS, dan subquery di dalam putaran 6.

Median per putaran (ms). Kolom: SQL tanpa saringan / SQL C / SQL EXISTS / SQL subquery / HTTP Teacher / HTTP Student.

| Tingkat | Putaran | tanpa | C | EXISTS | subquery | HTTP Teacher | HTTP Student |
|---|---|---|---|---|---|---|---|
| Siswa | a | 2,77 | 3,26 | 10,42 | 10,81 | 15,57 | 15,76 |
| Siswa | b | 2,81 | 3,30 | 10,50 | 9,87 | 16,62 | 16,60 |
| Siswa | c | 4,93 | 9,08 | 11,13 | 10,46 | 15,79 | 16,48 |
| Kelas | a | 3,16 | 3,64 | 13,56 | 16,44 | 15,42 | 16,60 |
| Kelas | b | 2,99 | 3,67 | 13,47 | 12,17 | 15,41 | 16,32 |
| Kelas | c | 7,89 | 5,37 | 24,74 | 11,31 | 42,42 | 45,77 |
| Sekolah | a | 3,26 | 3,81 | 4,46 | 10,12 | 16,37 | 17,10 |
| Sekolah | b | 3,62 | 5,97 | 4,26 | 11,25 | 17,77 | 18,29 |
| Sekolah | c | 3,27 | 4,26 | 4,47 | 11,00 | 15,00 | 17,15 |

**Statistik penentu** (median dari tiga putaran, dihitung dari tabel di atas):

| Tingkat | C\* (SQL) | rasio C (a, b, c) | E\* (EXISTS) | Q\* (subquery) | S\* (HTTP Student) | H\* (HTTP) | Ambang C |
|---|---|---|---|---|---|---|---|
| Siswa | +0,49 | 1,18 / 1,17 / 1,84 | +7,65 | +7,06 | 16,48 | +0,19 | terpenuhi |
| Kelas | +0,48 | 1,15 / 1,23 / 0,68 | +10,48 | +9,18 | 16,60 | +1,18 | terpenuhi |
| Sekolah | +0,99 | 1,17 / 1,65 / 1,30 | +1,20 | +7,63 | 17,15 | +0,73 | terpenuhi |

**Penerapan aturan yang ditetapkan sebelum mengukur:** pada ketiga tingkat C\* <= +10 ms (juga <= 2 kali dasar), H\* <= +20 ms, dan S\* < 50 ms. Maka **C memenuhi kriteria "C berhasil"**. Kegagalan kecil dan signifikan tidak berlaku, jadi tidak ada perbaikan terbatas yang diperlukan.

**Penyebab dari `EXPLAIN` tingkat kelas (konsisten di ketiga putaran):** pada C klausa kelas dievaluasi sebagai join filter atas kolom `rombels` dari baris yang sudah di-join; `shared hit` 5.885 dibanding 5.883 tanpa saringan; waktu eksekusi sekitar 2 sampai 4 ms. Pada EXISTS subplan kelas dijalankan 1.050 kali (sekali per kandidat), `shared hit` 15.334, waktu eksekusi sekitar 12 sampai 21 ms. Subquery memindai seluruh `students` (4.210 baris lolos dari 13.051), waktu eksekusi sekitar 10 sampai 17 ms. Ini sebab struktural (jumlah pekerjaan), bukan kebetulan kecepatan mesin.

**Hal yang perlu diketahui sebelum memutuskan:**

1. **Mesin lebih cepat memengaruhi ambang absolut.** EXISTS di mesin ini hampir memenuhi ambang (E\* +7,65 dan +1,20; hanya tingkat kelas +10,48 yang sedikit di atas +10 ms, dan sekitar 4,3 sampai 4,5 kali dasar pada putaran a dan b). Kemenangan C sebagian besar adalah *relatif*: C\* di bawah 1 ms melawan 7 sampai 10 ms pada EXISTS dan subquery di tingkat siswa dan kelas. Pada mesin atau database yang lebih lambat, selisih absolut itu membesar mengikuti rasio yang sama.
2. **Putaran 6c tingkat kelas berderau.** Baseline HTTP Teacher 42,42 ms (putaran lain sekitar 15), SQL tanpa saringan 7,89 ms (lainnya sekitar 3), dan C\* negatif (-2,52 ms). Median tiga putaran meredam ini; keputusan tidak bergantung pada putaran 6c (dengan hanya putaran a dan b, hasilnya sama).
3. **Putaran 6c tingkat siswa:** C 9,08 ms atau 1,84 kali dasar (dasar 4,93 ms, naik dari 2,8); masih di bawah 2 kali dan di bawah +10 ms, tetapi paling dekat ke batas dibanding putaran lain.
4. **Bentuk ketiga aturan premium.** C menambah satu bentuk SQL aturan (di samping `evaluate()` dan `wherePremium()`), khusus ranking. Dijaga `PremiumRankingPredicateTest` (6 test, lulus di lokal), tetapi mengubah salah satu bentuk tanpa yang lain kini perlu perhatian reviewer pada tiga tempat. Argumen kesetaraan ada di bagian "Opsi C" di atas.
5. **Belum diukur:** Preview dengan latensi Supabase (dikerjakan di FEAT-TEST-001); data produksi sungguhan; HTTP dan SQL untuk C pada angkatan jauh lebih besar dari 1.051 kandidat (tambahan C berbanding lurus dengan kandidat, tidak dengan ukuran tabel, menurut bentuk rencana; ini inferensi, bukan pengukuran).

**Keputusan Pemilik (11 Des 2026): C dipertahankan**, berdasarkan hasil putaran 6 dan rekomendasi di atas. Opsi A (EXISTS apa adanya) tidak dipakai. PREM-002 belum dinyatakan selesai; masih menunggu review dan pengujian lanjutan.

#### Tabel review (pemeriksaan pembanding oleh Claude, 11 Des 2026)

| No | Yang diperiksa | Hasil | Catatan |
|---|---|---|---|
| 1 | Statistik penentu dihitung ulang dari tiga berkas `perf-prem-002-r6a/b/c.txt` | Sesuai tabel di atas | Median per tingkat dari tiga putaran. |
| 2 | Aturan putaran 6 diterapkan persis seperti ditulis sebelum mengukur | Sesuai | Protokol dan ambang tidak diubah; tidak ada putaran dibuang atau diulang. |
| 3 | Hasil test lokal Pemilik | Sesuai harapan | Filter `Premium` 76 passed + 1 dilewati; suite penuh 779 passed + 1 dilewati; 0 gagal. Dilaporkan Pemilik; **tidak dijalankan Claude** (sandbox tanpa PHP dan PostgreSQL). |
| 4 | `FEAT-PREM-002-fix5.patch` lalu `fix6.patch` terhadap isi `origin/feat/prem-002` | Bersih | `git apply --check` di sandbox; urutan fix5 dahulu. |
| 5 | `PremiumResolver::wherePremiumInRanking()` dibaca | Sesuai rencana | Nama tabel divalidasi regex, semua nilai di-bind, T dibulatkan dan perbandingan `>` strict seperti `wherePremium()`; tiga klausa sama dengan rumus di bagian Opsi C. |
| 6 | `RankingService::baseQuery()` dibaca | Sesuai | Student tanpa scope mendapat `1 = 0` (fail-closed); Teacher tanpa saringan; query sudah join `rombels` dan `student_class_assignments`, jadi kolom yang dirujuk predikat tersedia. |
| 7 | Komentar header `RankingService` (sekitar baris 31) masih menyebut `wherePremium` | Temuan kecil | Tidak diubah (di luar instruksi); perapian pada patch berikutnya. |
| 8 | `PremiumRankingPredicateTest` dan `PremiumResolverSqlTest` | Tidak diverifikasi Claude | Hanya bergantung pada hasil lokal Pemilik (butir 3). |
| 9 | Perilaku di Preview (latensi Supabase) dan data produksi | Belum diperiksa | Masuk FEAT-TEST-001. |

#### Pemeriksaan pembanding atas `6e11bc8` (13 Des 2026) dan perapian

**STATUS EKSEKUSI:** dijalankan di sandbox (PHP 8.3.6, PostgreSQL 16) hanya sebagai pembanding; hasil lokal Pemilik (PHP 8.3.30, dilaporkan 13 Des 2026): `PremiumBoundaryTest` 4 lulus; filter `Premium` 80 lulus + 1 dilewati (probe); suite penuh 783 lulus + 1 dilewati, 0 gagal. Angka ini dilaporkan Pemilik dan tidak dijalankan Claude. Di sandbox: filter `Premium` + `Gamification` 108 lulus + 1 dilewati sebelum patch; `PremiumBoundaryTest` 4 lulus (64 assertion); suite penuh 775 lulus + 1 dilewati + 8 gagal, kedelapannya test lingkungan yang sudah diketahui (`Deploy\\TrustedProxies*Test`, `Security\\EnforceHttpsTest`). Uji mutasi sementara pada `wherePremiumInRanking()` (tidak ada yang disimpan di patch): mengubah `>` menjadi `>=` pada tingkat siswa, rombel, atau sekolah, mematikan klausa sekolah, atau mematikan klausa kelas membuat test gagal. Menghapus syarat `academic_year_id`, `school_id = ?`, atau `status = 'active'` pada klausa kelas TIDAK membuat test gagal (lihat butir 1).

| No | Yang diperiksa | Hasil | Bukti dan catatan |
|---|---|---|---|
| 1 | `wherePremiumInRanking()` setara dengan `evaluate()` pada semua kombinasi; `PremiumRankingPredicateTest` mengunci kesetaraan | Sesuai, dengan catatan | `PremiumResolver.php` method `wherePremiumInRanking`; `PremiumRankingPredicateTest` (6 test, lulus di sandbox) membandingkan ranking, EXISTS, dan PHP pada 8 kombinasi, batas T, tahun tidak aktif, dan pindah rombel; mutasi pada operator `>` dan pada klausa sekolah/kelas tertangkap. **Catatan:** tiga syarat pada klausa kelas (`academic_year_id = ?`, `school_id = ?`, `status = 'active'`) tidak dikunci mandiri karena query ranking sudah menjamin invarian yang sama (`baseQuery` menyaring `status = active`; rombel/angkatan menyaring rombel tahun aktif). Tidak berdampak selama pemanggil menjaga invarian itu. Untuk siswa dengan `school_id` berbeda dari sekolah pemanggil: pernyataan awal saya terlalu longgar; analisis dan test yang benar ada di bagian "Tindak lanjut 13 Des 2026" di bawah tabel ini. |
| 2 | Batas T, T+1 detik, T-1 detik pada tingkat siswa, rombel, dan sekolah | Sesuai setelah `PremiumBoundaryTest` | Sebelumnya T dan T+1 detik tercakup di `PremiumRankingPredicateTest` untuk ketiga tingkat, tetapi T-1 detik tidak ada eksplisit dan celah lama benar: `PremiumResolverSqlTest` tidak memuat rombel == T maupun sekolah T-1 hari. `PremiumBoundaryTest` (baru) menguji T-1 hari, T-1 detik, T, T+1 detik pada tiga tingkat terhadap tiga bentuk aturan, termasuk `premium_until` efektif, dan kombinasi tingkat di batas dengan tingkat lain. Lulus di sandbox. |
| 3 | Student premium selalu melihat dirinya; non-premium tidak tampil; `meta.total` dan paginasi; Teacher semua siswa; Headmaster dan Super Admin 403 | Sesuai | `PremiumGatingTest`: `ranking_rombel_student_premium_hanya_memuat_siswa_premium`, `ranking_angkatan_...`, `ranking_teacher_tetap_memuat_seluruh_siswa`, `ranking_hanya_headmaster_dan_super_admin_tetap_403_forbidden`, `ranking_premium_sendirian_...`, `ranking_student_premium_paginasi_...`; `PremiumRankingPredicateTest` membandingkan ranking Student dengan ranking Teacher yang disaring aturan PHP. Route `role:teacher,student` + `premium` (`routes/v1/gamification.php`). Catatan lama tetap berlaku: T dibaca terpisah oleh middleware dan ranking (butir 8 "Keputusan teknis"). |
| 4 | 403 `premium_required` untuk Student non-premium (termasuk `academic_year_id` salah); poin tetap dihitung; `poin_awarded` tampil | Sesuai | `EnsurePremium`; `rankings_student_non_premium_403_premium_required_sebelum_validasi_lain` (query `academic_year_id=999999`, `rombel_id` salah, `per_page=101`); `gamification_me_student_non_premium_403_...`; `isi_kebiasaan_riwayat_dan_panduan_tetap_berfungsi_dan_poin_tetap_dihitung_untuk_non_premium`. |
| 5 | Tidak ada perubahan skema atau migrasi pada `6e11bc8` dibanding `d3d8d50` | Sesuai | `git diff --name-only d3d8d50 6e11bc8`: `RankingService.php`, `PremiumResolver.php`, `docs/team-log/FEAT-PREM-002.md`, `PremiumRankingPredicateTest.php`, `RankingPerformanceProbeTest.php`. Tidak ada berkas di `database/`. |
| 6 | Jumlah query ranking tidak tumbuh per baris | Sesuai pada kode dan pengukuran sementara; tidak dikunci test | Predikat memakai satu `whereRaw` dengan bind, tanpa query per baris; level dihitung batch. Pengukuran sementara di sandbox (Student premium, `per_page=100`): 3 baris 10 dan 11 query (rombel, angkatan), 15 baris 11 dan 11 query. Pengukuran ini tidak disimpan. **Gap (ditutup di "Tindak lanjut 13 Des 2026" dengan `RankingQueryCountTest`):** tidak ada test yang mengunci jumlah query ranking Student premium (`RankingTest` baris sekitar 401 hanya menghitung query `gamification_levels`). Tidak ditambahkan karena di luar butir 2. |
| 7 | Probe performa `RankingPerformanceProbeTest` dan latensi Preview | Tidak diperiksa | Dilewati kecuali `RUN_PERF=1`; masuk FEAT-TEST-001. |

**Perapian (komentar dan dokumen saja, tanpa logika):** komentar header `RankingService` dan docblock `PremiumResolver` (kelas dan `wherePremium`) kini menyebut `wherePremiumInRanking` untuk ranking dan menyatakan `wherePremium` tidak lagi dipakai ranking; log ini: ringkasan ranking, butir `wherePremium()`, keputusan teknis no. 4 (ditandai digantikan opsi C), dan "Untuk reviewer" no. 1. Bagian putaran 2 sampai 5 yang menyebut EXISTS sebagai varian ranking dibiarkan karena riwayat yang berlabel jelas. Addendum Premium (`API-Contract-v1.3-Addendum-FEAT-Premium.md`) tidak ada di cabang ini, jadi tidak diubah.

#### Tindak lanjut 13 Des 2026 (basis `082c043`)

**STATUS EKSEKUSI:** dijalankan di sandbox (PHP 8.3.6, PostgreSQL 16) hanya sebagai pembanding; hasil lokal Pemilik (PHP 8.3.30, dilaporkan 13 Des 2026, pada `28c9516` yang memuat tindak lanjut ini): filter `Premium` 87 lulus + 1 dilewati; suite penuh 790 lulus + 1 dilewati, 0 gagal, 5.090 assertion; angka ini dilaporkan Pemilik dan tidak dijalankan Claude. Tidak ada perubahan kode aplikasi, migrasi, atau aturan bisnis; hanya test dan dokumen.

**1. Jumlah query ranking Student (`RankingQueryCountTest`, 3 test).** Bandingkan jumlah query pada 2 dan 22 siswa tambahan untuk `GET /rankings/rombel` dan `/angkatan`, pada premium tingkat siswa, rombel, dan sekolah; yang dikunci adalah kesamaan jumlah (bukan angka mutlak), dan jumlah baris yang tampil harus bertambah. Satu request pembuka tidak dihitung: request pertama di satu proses test memakai satu query `users` lebih sedikit (pemanasan autentikasi), itulah sumber selisih 10 dan 11 pada pengukuran sementara sebelumnya. Sesudah itu 11 query konstan: dua `users`, pemeriksaan profil siswa, profil siswa, status premium (middleware), tahun ajaran aktif, assignment, rombel, hitung total, halaman, level. Uji mutasi sementara: menambah satu query per baris di `RankingService` membuat ketiga test gagal.

**2. `students.school_id` berbeda (`PremiumRankingSchoolMismatchTest`, 4 test).** Temuan: `student_class_assignments.school_id` hanya salinan `rombels.school_id`; tidak ada constraint database yang mengikat `students.school_id` ke sekolah rombel, hanya pemeriksaan di service (`StudentService`, `StudentClassAssignmentService::store`, `cross_school_nisn`). Jadi kasus ini hanya muncul dari data yang diubah di luar jalur aplikasi. Aturan premium (errata DB bagian 3, dikutip docblock `PremiumResolver`) menilai tingkat sekolah dari **sekolah siswa** dan rombel dari tahun ajaran aktif **sekolah siswa**; ranking mengikuti itu. Yang dikunci:

- Anomali sederhana (siswa di rombel V tetapi `school_id` = O): premium rombel V dan premium sekolah V **tidak** berlaku untuk siswa itu; premium sekolah O dan premium tingkat siswa berlaku; ranking Student sama dengan aturan PHP; Teacher tetap melihat semua siswa.
- Invarian: ranking Student tidak pernah lebih longgar daripada aturan PHP (tidak ada siswa non-premium yang tampil). Alasan: klausa kelas hanya benar bila `students.school_id` = sekolah pemanggil dan assignment aktif pada tahun aktif sekolah itu, yaitu persis assignment yang dipakai `evaluate()`.
- Anomali ganda (assignment memakai tahun ajaran sekolah siswa tetapi rombel milik sekolah lain; bentuk yang ditolak `assertRombelMatchesAcademicYear`): aturan PHP menilai siswa premium, ranking menyembunyikannya. Ini **perilaku saat ini (fail-closed)**, bukan aturan bisnis baru; dikunci agar perubahan di masa depan disengaja.
- Syarat pengaman klausa kelas (`status = 'active'`, `academic_year_id` = tahun aktif, `school_id` = sekolah pemanggil) dikunci langsung pada predikat. Sebelumnya mutasi yang menghapus ketiganya lolos; kini masing-masing membuat test gagal.

**Keputusan teknis (mohon dikonfirmasi):** tidak ada perubahan kode: perilaku sudah aman (tidak ada kebocoran) dan konsisten dengan aturan. Mengikat `students.school_id` ke sekolah rombel di database akan butuh migrasi dan di luar PREM-002; bila diinginkan, jadikan keputusan terpisah (tidak ada di SoT yang dibaca). DF-08 sampai DF-15 dan addendum Premium tidak ada di repo cabang ini; rujukan aturan di atas memakai docblock `PremiumResolver` yang mengutipnya.

#### Pemeriksaan akhir dan keputusan DONE (13 Des 2026, `28c9516`)

**Dasar pemeriksaan:** kode, test, dan log pada `28c9516` (dibaca; `git diff 082c043 28c9516` pada `app/`, `database/`, `routes/`, `bootstrap/`, `config/` kosong, jadi kode aplikasi identik dengan `082c043`), Task Board v2.0 rev. 6 (baris PREM-002), Authorization Matrix v5.4 DRAF #39, #75, #76, #77 (tidak ada konflik dengan implementasi), dan hasil lokal Pemilik yang dilaporkan (PHP 8.3.30). **Keputusan: layak DONE.** Seluruh bukti pengujian lokal untuk `28c9516` tersedia (butir (8)).

| AC Board | Bukti | Hasil |
|---|---|---|
| (1) Student non-premium: `gamification/me` dan ranking 403 `premium_required` | `PremiumGatingTest` (`gamification_me_student_non_premium_403_...`, `rankings_student_non_premium_403_premium_required_sebelum_validasi_lain`) | Sesuai |
| (2) Ranking Student premium hanya siswa premium; Teacher tidak berubah | `PremiumGatingTest` (ranking rombel, angkatan, Teacher, HM/SA 403, paginasi), `PremiumRankingPredicateTest` (ranking Student = Teacher disaring aturan PHP) | Sesuai |
| (3) Dashboard non-premium: `poin` dan `gamification_level` null | `PremiumGatingTest::dashboard_student_non_premium_...` | Sesuai |
| (3b) `GET /students` dan `/{id}` sendiri: `poin` null, penyamaran di satu tempat | `PremiumGatingTest::get_students_list_dan_detail_...`; inventaris di log | Sesuai |
| (4) Isi kebiasaan, riwayat, panduan tetap 200; `poin_awarded` tampil; poin tetap bertambah | `PremiumGatingTest::isi_kebiasaan_riwayat_dan_panduan_...` | Sesuai |
| (5) Tabel pemeriksaan per endpoint | bagian "Inventaris" di log | Sesuai |
| (6) Status dari database pada tiap request | `EnsurePremium` memakai `PremiumResolver`; `PremiumGatingTest::perubahan_premium_berlaku_pada_request_berikutnya_...` | Sesuai |
| (7) Performa ranking angkatan diukur | Putaran 6: C\* di bawah +10 ms, H\* di bawah +20 ms, S\* di bawah 50 ms pada tiga tingkat; keputusan Pemilik 11 Des 2026 (opsi C). Jumlah query ranking dikunci `RankingQueryCountTest` | Sesuai (lokal); Preview di FEAT-TEST-001 |
| (8) Suite penuh hijau; perapian komentar dan dokumen | Lokal Pemilik pada `28c9516` (PHP 8.3.30): filter `Premium` 87 lulus + 1 dilewati, suite penuh 790 lulus + 1 dilewati, 0 gagal, 5.090 assertion; sebelumnya pada `082c043`: 80 + 1 dilewati dan 783 + 1 dilewati, 0 gagal (selisih +7 = tujuh test baru). Komentar `RankingService` dan docblock `PremiumResolver` sudah menyebut `wherePremiumInRanking` | Sesuai |
| Butir "Menunggu" Board: dua test batas (rombel == T, sekolah T - 1 hari) | `PremiumBoundaryTest` (4 test) | Selesai |
| Pemeriksaan pembanding opsi C | Tabel review 13 Des 2026 di atas: tidak ada butir "Tidak sesuai" | Selesai |
| Tambahan: kunci jumlah query dan perbedaan `students.school_id` | `RankingQueryCountTest` (3), `PremiumRankingSchoolMismatchTest` (4) | Selesai (hasil lokal: butir (8)) |

**Catatan tentang syarat lama "belum DONE sampai review opsi C (FEAT-REVIEW-001) dan uji Preview (FEAT-TEST-001)":** syarat itu melingkar, karena FEAT-REVIEW-001 bergantung pada FEAT-PREM-002 dan FEAT-TEST-001 bergantung pada FEAT-REVIEW-001. Preseden Board: FEAT-PREM-001, FEAT-QR-001, dan lainnya DONE dengan kode, test, dan review silang, sedangkan uji Preview dikerjakan di FEAT-TEST-001. Review opsi C dipenuhi pemeriksaan pembanding di atas; uji Preview tetap di FEAT-TEST-001 (draf kasus D, E, G3, G5).

**Sisa dan catatan (tidak menahan DONE):**

1. **Hasil lokal 7 test baru di `28c9516` (`RankingQueryCountTest` 3, `PremiumRankingSchoolMismatchTest` 4): SELESAI.** Tercakup dalam hasil lokal Pemilik pada `28c9516`: filter `Premium` 87 lulus + 1 dilewati (80 + 7) dan suite penuh 790 lulus + 1 dilewati (783 + 7), 0 gagal, 5.090 assertion (butir (8)). Bukan lagi sisa; suite penuh gabungan di FEAT-INTEG-001 tetap dijalankan seperti biasa.
2. **Komentar header test lama** ("STATUS EKSEKUSI: ditulis tanpa menjalankan PHP") pada tujuh berkas test Premium sudah usang karena test itu sudah dijalankan di lokal. Hanya komentar; tidak diubah (tidak menahan DONE). Catatan status resmi adalah log ini.
3. **Integritas `students.school_id`:** tidak ada constraint database yang mengikatnya ke sekolah rombel (hanya service). Perilaku ranking aman dan terkunci test; penutupan di database butuh migrasi dan keputusan terpisah di luar PREM-002.
4. **Merge:** belum; urutan merge FEAT-AUDIT-001, FEAT-SCHOOL-001, FEAT-QR-001, FEAT-PREM-001, lalu FEAT-PREM-002, lewat FEAT-INTEG-001.

## Keputusan teknis yang saya ambil (mohon dikonfirmasi reviewer)

1. Middleware **mengembalikan respons** `errorResponse(..., 403, [], 'premium_required')` (pola `CheckRole`), bukan melempar exception.
2. Student **tanpa profil siswa** dianggap non-premium (fail-closed).
3. `StudentResource` menyamarkan `poin` berdasar role pemanggil; bila `PremiumStatus` tidak terpasang pada baris yang dilihat Student, `poin` disamarkan (fail-closed).
4. [Putaran 1 sampai 5; **digantikan opsi C**, kini `wherePremiumInRanking()`] Saringan ranking memakai **EXISTS berkorelasi** pada `students`, bukan join, supaya jumlah baris dan indeks yang dipakai ranking lama tidak berubah (subquery tak-berkorelasi dicoba dan tidak dipakai; lihat AC (7)).
5. T dibulatkan ke detik (perubahan kecil pada `PremiumResolver::now()` dari PREM-001; hasil PREM-001 tidak berubah karena nilai `premium_until` selalu detik penuh).
6. Fixture lama dibuat premium lewat **sekolah** (bukan mengubah tiap test) agar perubahan di test lama sekecil mungkin; konsekuensinya semua siswa di test yang memakai `CreatesGamificationFixtures` premium. Test non-premium memakai `PremiumTestHelpers`.
7. Dashboard non-premium **tidak menjalankan query level** (hemat satu query).
8. Batas waktu `middleware` dan `ranking` dihitung terpisah (T dibaca dua kali per request): pada pergantian detik tepat saat kedaluwarsa, pemanggil yang baru lewat bisa tidak muncul di rankingnya sendiri. Dampaknya nol secara praktis; dicatat agar reviewer tidak kaget.

## Keterbatasan yang diterima (DF-11)

Karena `poin_awarded` per entri tetap tampil, Student non-premium dapat menjumlahkannya dari `GET /habits/entries` untuk mendekati total poin. Yang dikunci adalah angka total, level, dan ranking.

## Catatan rilis (masuk FEAT-RELEASE-001)

- Tidak ada migration, env, atau dependensi baru pada FEAT-PREM-002; ia bergantung pada migration `premium_until` (FEAT-PREM-001) yang jalan lebih dulu.
- **Dampak FE:** `GET /gamification/me` dan `GET /rankings/*` kini bisa 403 `premium_required` untuk Student (tampilkan layar terkunci, bukan galat); `poin` dan `gamification_level` bisa `null` pada dashboard dan data siswa sendiri; `is_premium` dari PREM-001 menentukan tampilan. Pemilik menyampaikan ke tim FE.
- Kinerja: pada protokol reviewer (3.030 rombel, 13.051 siswa, 1.051 kandidat) saringan ranking (EXISTS berkorelasi) menambah SQL +2,1 / +19,2 / +25,4 ms (tingkat sekolah / siswa / kelas) dan HTTP Student 24 / 54 / 67 ms (putaran 5). **Di atas ambang pada tingkat siswa dan kelas; keputusan Pemilik menunggu (bagian Putaran 5, hasil).** Dengan opsi C (putaran 6, mesin dan PostgreSQL 17.12 berbeda): SQL +0,49 / +0,48 / +0,99 ms (siswa / kelas / sekolah) dan HTTP Student 16,5 / 16,6 / 17,2 ms, ketiganya di bawah ambang; Pemilik memutuskan mempertahankan C (11 Des 2026). Pengukuran di Preview (latensi Supabase) dikerjakan di FEAT-TEST-001.

## Untuk reviewer

1. `evaluate()`, `wherePremium()`, dan `wherePremiumInRanking()` adalah tiga bentuk satu aturan; `PremiumResolverSqlTest`, `PremiumRankingPredicateTest`, dan `PremiumBoundaryTest` mengunci kesetaraannya. Mengubah salah satu tanpa yang lain harus membuat test merah.
2. Pastikan tidak ada penyamaran `poin` yang ditambal per endpoint (hanya `DashboardService` dan `StudentResource`).
3. Pastikan route `premium` selalu SESUDAH `role:` pada `gamification/me` dan `rankings/*` (urutan pemeriksaan).
4. Perubahan test lama hanya pada fixture `makeSchool()` dan helper `PremiumTestHelpers::api()`; tidak ada ekspektasi test lama yang diubah.
5. AC (7): putaran 5 menunjukkan ambang tidak terpenuhi; Pemilik memilih mencoba opsi C. Mohon periksa `wherePremiumInRanking()` (bentuk ketiga aturan premium) terhadap `evaluate()` dan argumen kesetaraannya, `PremiumRankingPredicateTest`, dan hasil putaran 6 (bagian "Putaran 6, hasil", termasuk catatan derau putaran 6c dan pengaruh mesin yang lebih cepat).
