# API Contract v1.3 — Addendum: FEAT — premium tiga tingkat dan penguncian fitur siswa

Status: **DRAF FEAT-DOC-001** (Orang 2), 1 Des 2026, diperbarui setelah jawaban Pemilik atas K-1 s/d K-4, dan direvisi 2 Des 2026 memuat tindak lanjut review Orang 1 (T-1, T-2) dan perapian dari konfirmasinya (penyamaran `poin` hanya untuk pemanggil Student). Dasar: `SoT-Amendment-FEAT-DF01-DF22.md` bagian 1 (DF-08 s/d DF-15; diperlakukan berlaku atas instruksi Pemilik 1 Des 2026, tanda tangan tertulis menyusul), Authorization Matrix v5.4 baris #72 s/d #77, API Contract v1.3 §10, §11, §14, §17, §23, §24, §25 dan addendum INTEG-ME-001. Sifat perubahan: field baru bersifat additive; **perilaku baru** pada endpoint lama hanya untuk Student non-premium (bagian 4). Pembayaran mandiri tidak dibahas di sini (addendum FEAT-Payment, FEAT-DOC-003); satu-satunya titik temunya: pembayaran akan menulis `students.premium_until` (tingkat siswa) sebagai aksi SYSTEM.

## 1. Definisi premium (satu-satunya rumus)

Rumus ini diimplementasikan di **satu** service (`PremiumResolver`) dan dipakai semua pemanggil; tidak boleh disalin ke tempat lain.

- Waktu acuan **T** = waktu sekarang UTC yang dihasilkan aplikasi (satu nilai per request, dikirim sebagai parameter query; **bukan** `now()` database, karena kolom bertipe `timestamp` tanpa zona waktu dan aplikasi berjalan UTC).
- Sebuah `premium_until` **aktif** bila tidak `NULL` dan **lebih besar dari T** (strict: tepat sama dengan T berarti tidak aktif).
- Siswa **premium** bila **salah satu** aktif:
  1. `students.premium_until` siswa itu (tingkat siswa);
  2. `rombels.premium_until` rombel dari assignment `active` siswa pada Academic Year yang `is_active` di sekolah siswa (resolver yang sama dengan INTEG-ME-001, `activeAssignmentInCurrentAcademicYear()`) (tingkat kelas);
  3. `schools.premium_until` sekolah siswa, `students.school_id` (tingkat sekolah).
- **`premium_until` efektif** = nilai terbesar di antara yang aktif; `null` bila tidak ada yang aktif.
- Konsekuensi yang disengaja: siswa tanpa assignment aktif hanya dinilai dari tingkat 1 dan 3; siswa yang pindah rombel mengikuti premium rombel barunya; rombel dibuat per tahun ajaran (`rombels.academic_year_id`), jadi premium kelas **tidak terbawa** ke rombel tahun ajaran berikutnya; siswa baru di sekolah atau kelas premium otomatis premium; masa habis berlaku seketika tanpa penjadwal (dihitung saat dibaca).
- Status premium **tidak** disimpan di JWT. Dibaca dari database pada setiap request, sehingga perubahan berlaku pada request berikutnya tanpa login ulang.

## 2. Field baru pada respons (selalu di AKHIR objek `data`)

| Endpoint | Pemanggil | Field baru |
|---|---|---|
| `GET /auth/me` | Student | `is_premium` (bool), `premium_until` (ISO 8601 UTC atau `null`, efektif) |
| `GET /dashboard/student` | Student | `is_premium`, `premium_until` (sama) |
| `GET /students` (list) dan `GET /students/{id}` | Super Admin, Headmaster, Teacher, Student (sendiri) | `is_premium`, `premium_until` (efektif), setelah field lain (termasuk `qr_regenerated_at` untuk Teacher) |
| `GET /students/{id}` | **hanya Super Admin** | `premium_sources`: `{ "student": ISO\|null, "rombel": ISO\|null, "school": ISO\|null }`, nilai mentah per tingkat (termasuk yang sudah lewat), untuk layar kelola premium |
| `GET /schools`, `GET /schools/{id}`, `PATCH /schools/{id}` | Super Admin | `premium_until` (nilai mentah tingkat sekolah), ditaruh **setelah** `kecamatan` dan `kabupaten` (urutan: `kecamatan`, `kabupaten`, `premium_until`) |
| `GET /schools/{school_id}/rombels` (bagian 3.5) | Super Admin | `premium_until` (nilai mentah tingkat rombel) |

Format waktu sama dengan `qr_regenerated_at`: ISO 8601 UTC. Role lain pada `GET /auth/me` tidak berubah. Endpoint daftar menghitung status dengan **jumlah query tetap** (join atau subquery), tidak N+1; dikunci test seperti INTEG-DASHHM-001.

## 3. Mengatur premium (hanya Super Admin; Matrix #72, #74)

Berlaku untuk semua endpoint bagian ini: wajib JWT; role selain Super Admin (Headmaster, Teacher, Student) 403 `forbidden`; tanpa token 401.

**Body (kecuali 3.4):** `{ "premium_until": "2027-01-31T16:59:59Z" }` atau `{ "premium_until": null }`.
- `premium_until`: ISO 8601 dengan zona waktu (offset `Z` atau `+07:00`), disimpan sebagai UTC. `null` mencabut premium pada tingkat itu. Nilai di masa lalu diterima (efeknya tidak aktif). Format salah atau field hilang: 422 `validation_failed`.
- Ini **penetapan nilai absolut** (set), bukan penambahan durasi. Pecahan detik pada `premium_until` dibuang (dipotong ke detik penuh) sebelum disimpan dan sebelum dibandingkan (keputusan teknis 2 FEAT-PREM-001, disetujui pada review Orang 1).
- Perubahan dicatat di `audit_logs` hanya bila nilai benar-benar berubah (D-14; "sama" = instan UTC identik). Request gagal tidak menghasilkan baris audit.

### 3.1 `PATCH /api/v1/students/{id}/premium`
`{id}` = `students.id`. Respons 200: `{ "data": { "student_id": 55, "premium_until": ISO|null, "is_premium": true, "effective_premium_until": ISO|null } }` (`premium_until` = tingkat siswa; dua lainnya hasil rumus bagian 1). Id tidak ada: 404. Audit: `student_premium_update`, `target_user_id` = `students.user_id`.

### 3.2 `PATCH /api/v1/rombels/{id}/premium`
Respons 200: `{ "data": { "rombel_id": 12, "premium_until": ISO|null } }`. Id tidak ada: 404. Audit: `rombel_premium_update`, `target_user_id = null`.

### 3.3 `PATCH /api/v1/schools/{id}/premium`
Respons 200: `{ "data": { "school_id": 3, "premium_until": ISO|null } }`. Id tidak ada: 404. Audit: `school_premium_update`, `target_user_id = null`.

### 3.4 `POST /api/v1/students/premium/bulk`
Body: `{ "student_ids": [55, 56], "premium_until": ISO|null }`. `student_ids`: 1 sampai 200 id, unik. Seluruh request **atomik**: ada id yang tidak ada → 422 `validation_failed` dengan `details[].field = "student_ids.N"`, `reason = "not_found"`, tanpa efek parsial; lebih dari 200 → 422. Respons 200: `{ "data": { "updated": 2, "unchanged": 0 } }`. Audit: satu baris `student_premium_update` per siswa yang nilainya berubah. Nilai yang sama pada siswa tertentu dihitung `unchanged` (200, tanpa audit).

### 3.5 `GET /api/v1/schools/{school_id}/rombels` (Super Admin, baca saja; Matrix #74)
Hanya untuk memilih rombel pada pengaturan premium. Query: `academic_year_id` (opsional; bawaan: tahun ajaran aktif sekolah itu; sekolah tanpa tahun ajaran aktif → `data: []`), `page`, `per_page` (§7; bawaan 20, maks 100). `academic_year_id` milik sekolah lain, atau yang tidak ada, menghasilkan daftar kosong (`data: []`), bukan 404 atau 422 (keputusan teknis 5 FEAT-PREM-001, disetujui pada review Orang 1). Item: `{ "id", "name", "grade_level", "academic_year_id", "premium_until" }`. Urutan: `grade_level ASC`, `name ASC`, `id ASC`. `meta`: `{page, per_page, total, total_pages}`. Sekolah tidak ada: 404.
**Baris Matrix #16 tidak berubah**: Super Admin tetap DENY pada `GET/POST/PATCH/DELETE /rombels...`; endpoint ini adalah jalur baca terpisah dan sempit.

### 3.6 Field ini tidak bisa diubah lewat endpoint lain
`premium_until` **bukan** bagian `$fillable` model `Student`, `Rombel`, `School`, dan hanya ditulis oleh service premium (memakai `forceFill` atau query langsung). Perilaku endpoint lama bila field ikut dikirim (dicocokkan dengan kode pada commit `e98fc26`):
- `PATCH /students/{id}` dan `PATCH /schools/{id}`: 422 `protected_field`, karena kedua request memakai allowlist `$allowed` (siswa: `name`, `gender`, `photo`; sekolah: `name`, `kecamatan`, `kabupaten`). **`premium_until` tidak boleh ditambahkan ke allowlist mana pun.**
- `POST /students`, `POST /schools`, `POST /rombels`, `PATCH /rombels/{id}`: field diabaikan. Controller hanya meneruskan `$request->validated()` dan `premium_until` tidak ada di `rules()`. Nilai tidak berubah. Kepala sekolah **tidak** dapat memberi premium pada kelasnya sendiri.
- Import siswa: kolom tidak ada di template; siswa baru `premium_until = null`.

## 4. Penguncian untuk Student non-premium (Matrix #75, #76, #77)

| Endpoint | Student premium | Student non-premium | Role lain |
|---|---|---|---|
| `GET /gamification/me` | 200 (seperti sekarang) | **403 `premium_required`** | tidak berubah (SA/HM/Teacher tetap 403) |
| `GET /rankings/rombel`, `GET /rankings/angkatan` | 200, **hanya memuat siswa premium** | **403 `premium_required`** | Teacher: 200 seluruh siswa (tidak berubah); Headmaster 403 (tidak berubah) |
| `GET /dashboard/student` | seperti sekarang | `poin: null`, `gamification_level: null` (key tetap ada); `is_premium: false` | n/a |
| `GET /students/{id}` (milik sendiri) | `poin` seperti sekarang | `poin: null` | SA/HM/Teacher melihat `poin` seperti sekarang |
| `GET /students` (daftar; untuk Student hanya baris dirinya sendiri) | `poin` seperti sekarang | `poin: null` pada baris sendiri | SA/HM/Teacher melihat `poin` seperti sekarang |
| `GET /students/{id}/gamification` | n/a | n/a | tidak berubah |
| `POST /habits/{habit_id}/entries`, `POST /bermasyarakat/entries`, `GET /habits/entries`, `GET /bermasyarakat/entries`, `GET /habits`, `GET /rombels/{id}/habit-guides` | 200 | **200 (tidak dikunci)**; `poin_awarded` per entri **tetap tampil** | tidak berubah |

Aturan:
- `GET /students` (daftar) dan `GET /students/{id}` memakai resource yang sama (`StudentListResource` mewarisi `StudentResource`, yang selalu memuat `poin`), jadi penyamaran `poin` untuk Student non-premium dilakukan **di satu tempat** (resource) dan berlaku untuk keduanya. Tidak boleh ditambal per endpoint.
- **Penyamaran `poin` hanya berlaku bila pemanggil adalah Student.** `StudentResource` yang sama juga dipakai oleh `POST /students` dan `PATCH /students/{id}` (Teacher) serta daftar dan detail untuk SA dan HM; untuk mereka `poin` tidak pernah disamarkan. Penentuannya berdasarkan **role pemanggil**, bukan status premium siswa yang ditampilkan.
- **Keterbatasan yang diterima (konsekuensi DF-11):** karena `poin_awarded` per entri tetap tampil, Student non-premium dapat menjumlahkannya dari `GET /habits/entries` untuk mendekati total poin. Ini bukan celah yang akan ditutup; yang dikunci adalah angka total, level, dan ranking.
- **Poin tetap dihitung** untuk semua siswa (`students.poin` dan Level naik seperti biasa; DF-12). Hanya tampilan yang dikunci.
- Urutan pemeriksaan pada `gamification/me` dan `rankings/*`: JWT → role (`student`/`teacher`) → **premium** (khusus Student) → validasi yang sudah ada (`academic_year_id`, `rombel_id`, dst.). Student non-premium selalu mendapat `premium_required`, tidak pernah galat tahun ajaran.
- 403 premium: `{ "error": { "code": "premium_required", "message": "Fitur ini hanya untuk siswa premium.", "details": [] } }`. Kode baru di katalog §9 (B. kode domain), terpisah dari `forbidden` agar FE bisa menampilkan layar terkunci dan bukan galat.
- **Ranking yang dilihat Student premium** hanya memuat siswa yang premium pada T (rumus bagian 1); definisi rombel/angkatan, urutan (`poin DESC, name ASC, id ASC`), dan pagination tidak berubah. `meta.total` menghitung baris yang tampil, sehingga angkanya bisa berbeda dari tampilan Teacher untuk rombel yang sama. Pemanggil premium selalu ikut tampil. Nama siswa non-premium tidak pernah tampil kepada Student mana pun (DF-13; lanjutan `SoT-Amendment-Ranking-Name.md`).
- Guru: tidak ada perubahan pada ranking, `GET /students/{id}/gamification`, rekap kelas, dan `GET /students` (kecuali field baru bagian 2).

## 5. Audit

| Aksi | `action` | `target_user_id` | `entity_type` | `entity_id` |
|---|---|---|---|---|
| Ubah premium siswa (satu atau massal) | `student_premium_update` | `users.id` siswa | `student` | `students.id` |
| Ubah premium rombel | `rombel_premium_update` | `null` | `rombel` | `rombels.id` |
| Ubah premium sekolah | `school_premium_update` | `null` | `school` | `schools.id` |
| Ubah kecamatan sekolah | `school_kecamatan_update` | `null` | `school` | `schools.id` |
| Ubah kabupaten sekolah | `school_kabupaten_update` | `null` | `school` | `schools.id` |

Nama action ditetapkan Pemilik (K-1): tiga nama per tingkat, bukan satu `premium_update`. Pola D-14 (hanya bila nilai berubah) dan D-15; semua ≤ 50 karakter. **Identitas entitas dicatat** (K-3) lewat dua kolom baru `entity_type` dan `entity_id` pada `audit_logs` (errata DB Design bagian 4), sehingga perubahan premium rombel dan sekolah dapat ditelusuri. Nilai sebelum dan sesudah `premium_until` tidak dicatat. Penulisan audit tetap non-blocking (D-16) dan dilakukan setelah transaksi commit.

## 6. Test yang diwajibkan (acuan reviewer)

**FEAT-PREM-001**:
- `PremiumResolver`: kombinasi 2³ = 8 dari (siswa, rombel, sekolah) aktif atau tidak; siswa tanpa assignment aktif; pindah rombel; rombel beda tahun ajaran (tidak aktif) tidak dihitung; batas tepat (`premium_until == T` tidak aktif, `T + 1 detik` aktif); `premium_until` efektif memilih yang terbesar di antara yang aktif;
- audit: kolom `entity_type` dan `entity_id` terisi benar per action (bagian 5), termasuk satu baris per siswa pada bulk dengan `entity_id` masing-masing; tidak ada baris untuk nilai yang sama atau request gagal;
- Endpoint bagian 3: role (SA 200; HM, Teacher, Student 403; tanpa token 401), 404, format tanggal salah 422, `null` mencabut, nilai sama tanpa audit, bulk atomik (id tidak ada, lebih dari 200, duplikat), `unchanged` dihitung benar;
- `GET /schools/{id}/rombels`: SA saja, bawaan tahun aktif, sekolah tanpa tahun aktif `[]`, pagination; `GET /rombels` tetap 403 untuk SA (#16 tidak berubah);
- bagian 3.6: `premium_until` ikut dikirim ke `POST/PATCH /students`, `/schools`, `/rombels` tidak mengubah nilai (422 untuk PATCH siswa dan sekolah, diabaikan untuk lainnya); `premium_until` tidak ada di `$fillable` maupun di allowlist;
- field bagian 2 hadir pada tiap endpoint dan peran yang disebut; `premium_sources` hanya untuk Super Admin; jumlah query pada `GET /students` tetap saat jumlah siswa naik.

**FEAT-PREM-002**:
- tabel bagian 4 baris demi baris untuk siswa premium (tiap tingkat) dan non-premium, **termasuk `GET /students` (daftar) dan `GET /students/{id}` untuk Student**: `poin` null pada non-premium di kedua endpoint, dan tidak berubah untuk SA, HM, Teacher;
- ranking: kelas campuran premium dan non-premium dilihat siswa premium (hanya premium), dilihat Teacher (semua); `meta.total` sesuai; siswa premium sendirian tetap 1 baris;
- `poin_awarded` tetap tampil pada POST dan GET entri untuk non-premium; `students.poin` tetap bertambah;
- urutan pemeriksaan: non-premium mengirim `academic_year_id` salah tetap mendapat `premium_required`;
- perubahan premium berlaku pada request berikutnya tanpa login ulang (token sama);
- performa ranking angkatan dengan penyaringan premium diukur dan dilaporkan (tidak lebih lambat dari angka dasar secara berarti).

## 7. Untuk penggabungan ke API Contract v1.4

§10 (`/auth/me`), §25 (`/dashboard/student`), §17 (`/students`), §11 (`/schools`): contoh respons menambah field bagian 2. §23: `GET /gamification/me` — Allowed Role Student kini bersyarat premium. §24: `Tersedia untuk Student dan Teacher` diubah menjadi "Student (premium) dan Teacher"; tambahkan aturan penyaringan bagian 4. §14: tidak ada endpoint rombel baru di bawah `/rombels` selain `PATCH /rombels/{id}/premium`. §9 katalog: `premium_required` (403). Daftar endpoint: `PATCH /students/{id}/premium`, `PATCH /rombels/{id}/premium`, `PATCH /schools/{id}/premium`, `POST /students/premium/bulk`, `GET /schools/{school_id}/rombels`.
