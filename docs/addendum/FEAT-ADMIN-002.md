# FEAT-ADMIN-002: Super Admin create/import Student, status import, dan import all-or-nothing

**Tanggal:** 10 Des 2026 (tahap pertama); 13 Des 2026 (tahap 002b, bagian 6) · **Dasar:** `SoT-Amendment-FEAT-ADMIN-DS01-DS08.md` (DS-02), keputusan pemilik 10 Des 2026 (penegasan di bawah), bukti `FEAT-ADMIN-002-bukti-E7-E8`. **Cabang:** `deploy/feat-admin-002` dari `deploy/vercel-pilot` (e98fc26). Perbedaan terhadap SoT hanya dicatat di bagian 5 (tidak ada SoT yang diubah).

## 1. Perubahan perilaku
| Hal | Sebelum | Sesudah |
|---|---|---|
| `POST /students` | Teacher | Teacher (tetap) + **Super Admin (global)** |
| `GET /student-imports/template`, `POST .../preview`, `POST .../commit`, `GET .../status/{batchId}` | Teacher | Teacher (tetap) + **Super Admin**. Headmaster dan Student 403. Status tetap hanya terbaca oleh pemilik batch (F-32), selain itu 404 |
| Scope create/import Super Admin | n/a | `school_id`, `rombel_id`, `academic_year_id` diturunkan dari `Rombel` yang diminta. Rombel harus ada (tidak ada: 422 `validation_failed` pada `POST /students` lewat aturan `exists`) dan berada pada Academic Year `is_active` sekolahnya, selain itu **422** `validation_failed` (tanpa kode baru). Teacher: tidak berubah (own active rombel, rombel lain 403) |
| Audit | tidak ada | **Hanya aksi Super Admin**: action `student_create` per siswa yang berhasil (baru atau reuse NISN), `target_user_id` = `users.id` siswa. Ditulis setelah commit (non-blocking). Teacher tidak diaudit |
| Import (Teacher **dan** Super Admin) | partial processing | **ALL-OR-NOTHING** |

Aksi Super Admin lain pada Student (PATCH, reset-password, inactive, graduate, class assignment) tetap 403.

## 2. All-or-nothing (berlaku Teacher dan Super Admin)
- `StudentImportService::commit()` memvalidasi semua baris (struktural), lalu memproses semua baris valid lewat `StudentService::store()` di dalam **satu transaksi luar**; `store()` memakai transaksi bersarang (savepoint) sehingga baris gagal tidak membuat transaksi aborted. Bila ada SATU kesalahan (struktural atau aturan bisnis: `duplicate_assignment`, `assignment_conflict`, `cross_school_nisn`, `nisn_conflicts_with_staff_username`, NISN kembar dalam file) atau exception, transaksi di-rollback: tidak ada User, Student, QR token, assignment, maupun audit yang tersimpan. Semua baris tetap diperiksa agar seluruh kesalahan dilaporkan sekaligus.
- Respons tetap **HTTP 200** dengan bentuk lama dan satu field tambahan `committed`:
  `{batch_id, committed, total_rows, processed_rows, successful_rows, rejected_rows, errors:[{row, field, code, message}]}`. Ditolak: `committed=false`, `successful_rows=0`, `rejected_rows` = jumlah baris bermasalah (tidak lagi berlaku `total = successful + rejected`), `errors` berurut nomor baris. Berhasil: `committed=true`, `rejected_rows=0`.
- `import_batches.status`: `done` (committed), `rejected` (ditolak, `failed_rows` memuat errors, terbaca lewat status), `failed` (exception). Nilai `rejected` baru; kolom `status` berupa string bebas, tanpa migration.
- Alur pengguna: perbaiki file, Preview ulang, Commit. Commit selalu menegakkan aturan; ~~Preview tetap hanya validasi struktural~~ (teks tahap pertama, **digantikan tahap 002b**: Preview kini menjalankan aturan bisnis secara read-only; lihat bagian 6.1).
- Import guru (Headmaster, `ImportService::generate()`) **tidak berubah** dan masih partial. `ImportService` hanya mendapat metode publik `validate()`.

## 3. Kode
`routes/v1/student.php`; `StudentService` (`createScope()` baru, `store(array, bool $deferAudit)`, audit Super Admin); `StudentImportService` (`assertOwnActiveRombel()` cabang Super Admin, `commit()` all-or-nothing, `normalizeResult()` dihapus karena tidak terpakai); `StudentImportController` (status batch, komentar); `ImportService::validate()`. Tahap 002b menambah berkas lain (bagian 6.2).

## 4. Test
`SuperAdminStudentCreateImportTest` (13 test). Dua test lama diubah: `StudentImportTest::headmaster_tidak_bisa_akses_endpoint_import_403` (pengguna Super Admin diganti Headmaster; 403 tetap) dan `StudentNisnStaffCollisionTest::import_baris_bentrok_staf_..._seluruh_import_ditolak` (asersi partial diganti all-or-nothing). Tanpa perubahan kode, 13 test baru gagal semua. Test tahap 002b: bagian 6.5.

## 5. Catatan perbedaan terhadap SoT (tidak diubah, untuk ditinjau)
1. **Dokumen Keputusan v4.0 §6.2, §13, §14 dan API Contract §3, §18, §28 menetapkan partial processing** (baris valid diproses, invalid dilewati). All-or-nothing adalah keputusan pemilik 10 Des 2026 dan bertentangan dengan SoT tertinggi; Authorization Matrix #26-#31 (import) tidak diperiksa. **Tahap 002b (13 Des 2026):** pembalikan ini dicatat di `SoT-Amendment-FEAT-Import-Student-AllOrNothing.md` (IMP-AON-01) yang **masih DRAF dan belum bertanda tangan**; sebelum ditandatangani, Dokumen Keputusan v4.0 §6.2 tetap tertulis partial processing.
2. Bentuk respons: field `committed` baru; invarian `total = successful + rejected` tidak berlaku saat ditolak.
3. DS bagian 3 menulis "tidak ada aksi audit baru"; `student_create` adalah action baru (keputusan pemilik A).
4. DS 2.1 tidak menyebut `status/{batchId}`; dibuka untuk Super Admin atas penegasan pemilik.
5. Kode 422 untuk rombel di Academic Year non-aktif tidak disebut DS; dipilih `validation_failed`.
6. Import guru oleh Headmaster tetap partial, jadi dua jenis import berperilaku berbeda.
7. Kolom `entity_*` (AUDIT-001) belum ada di basis cabang; audit `student_create` memakai `AuditLogService` apa adanya.

## 6. Tahap 002b (13 Des 2026): preview, satu sumber aturan, K1, probe performa

**Dasar:** HANDOFF-BE-ANAKTUMBUH-v2 bagian 5.1; `API-Contract-v1.3-Addendum-FEAT-Student-Import-AllOrNothing.md` bagian 4 dan 5; IMP-AON-01 (DRAF, belum bertanda). **Basis kode:** 9298798. Bagian 1 sampai 5 di atas adalah tahap pertama dan tidak diedit kecuali tiga catatan penggantian yang ditandai.

### 6.1 Preview (`POST /student-imports/preview`)
- `rombel_id` **wajib**. Tanpa `rombel_id`: 422 `validation_failed` (**perubahan breaking untuk FE**, lihat 6.8).
- Menjalankan **semua aturan commit secara read-only** (tanpa menyimpan data dan tanpa membuat akun): validasi struktural, `cross_school_nisn`, `nisn_conflicts_with_staff_username`, `duplicate_assignment`, `assignment_conflict`, dan NISN kembar dalam satu file.
- Respons 200 aditif: field lama tetap (`total_rows`, `valid_count`, `invalid_count`, `invalid_rows`, `sample_valid`) ditambah `errors[]` (`row`, `field`, `code`, `message`, bentuk sama dengan commit) dan `can_commit`. `valid_count` tetap berarti lolos validasi **struktural**.
- Batas 200 baris kini juga ditegakkan di preview (sebelumnya hanya commit). Kegagalan level file tetap 422 (`import_file_unparseable`, `import_header_invalid`, `validation_failed`).
- Commit tetap mengulang seluruh validasi di dalam transaksi (balapan data); preview yang lolos tidak menjamin commit lolos.

### 6.2 Satu sumber aturan
- `StudentService::enrollmentViolation()` (fungsi murni) dan `enrollmentException()` memuat aturan pendaftaran. `store()`, preview, dan `assertNisnNotStaffUsername()` memakainya (satu pesan F-53). Pemeriksaan di preview memakai query massal.
- Preview membentuk kesalahan dalam format internal yang sama dengan commit lalu melewati `normalizeErrors()` yang sama, sehingga paritas preview dan commit berasal dari konstruksi, bukan dari dua salinan aturan.
- `ImportService::summarize()` ditambahkan. `ImportService` hanya DITAMBAH: `generate()` dan import guru tidak diubah.
- Berkas yang berubah: `StudentImportController` (hanya meneruskan `rombel_id` pada preview), `StudentImportPreviewRequest`, `ImportService`, `StudentImportService`, `StudentService`.

### 6.3 K1 (berlaku pada `POST /students`, preview, dan commit)
| Pemanggil | Kondisi | Hasil |
|---|---|---|
| Teacher | rombel di luar kewenangan, bukan rombel aktifnya, atau tahun ajaran rombel tidak aktif | 403 `forbidden` |
| Super Admin | rombel tidak ada | 422 `validation_failed` |
| Super Admin | tahun ajaran rombel tidak aktif | 422 `validation_failed` |
| Headmaster, Student | semua endpoint import dan create | 403 |

Keputusan teknis kecil (bukan dari SoT): `createScope()` untuk Super Admin dengan rombel tidak ada kini **422** (sebelumnya 404). `assertOwnActiveRombel()` kini memanggil `createScope()` untuk semua role dan mengembalikan scope; pesan 403 Teacher berubah ke pesan `createScope`.

### 6.4 NISN kembar dalam satu file
Kode yang dihasilkan adalah `duplicate_assignment` pada baris kedua, sama di preview dan commit (tidak ada kode baru). Bila baris pertama gagal, baris kedua dinilai ulang dari keadaan awal (bukan duplikat).

### 6.5 Test
- Baru: `StudentImportAllOrNothingTest` (15), `StudentImportRealTransactionTest` (5; memuat kegagalan tak terduga, rollback, dan dua proses PHP bersaing), `StudentImportPerfProbeTest` (2, dilewati bawaan).
- Diubah hanya dengan menambah `rombel_id` pada panggilan preview: `StudentImportTest`, `SuperAdminStudentCreateImportTest`.
- Hasil lokal (PHP 8.3.30, basis 9298798 + patch) ada di `docs/team-log/FEAT-ADMIN-002.md`.

### 6.6 Probe performa: BELUM TERUKUR
`StudentImportPerfProbeTest` dijalankan dengan `RUN_PERF=1` dan mencetak waktu preview dan commit untuk 200 baris valid dan 200 baris dengan 100 bermasalah. **Tidak ada angka di dokumen ini.** Angka yang sah hanya dari Preview/Supabase. OPEN-02 (turunkan `MAX_ROWS` ke 100 bila commit 200 baris > 8 detik) tetap terbuka; `MAX_ROWS` tidak diubah di kode.

### 6.7 Temuan dan risiko
- Aturan duplicate/conflict masih ada di dua tempat: `enrollmentViolation()` dan `StudentClassAssignmentService::createAssignment()` (berkas itu tidak disentuh). Diamankan test paritas preview vs commit; penyatuan menjadi task lain.
- `Student::first()` di `store()` tanpa urutan, sedangkan preview memilih id terkecil per NISN. Berbeda hanya bila ada NISN ganda lintas sekolah (data tidak normal).
- `StudentImportRealTransactionTest` bersifat destruktif untuk DB test (`TRUNCATE ... CASCADE` di `setUp` dan `tearDown`); jangan dijalankan terhadap DB berisi data penting. Test dua proses memakai `proc_open` dan jeda waktu, sehingga berpotensi lambat atau tidak stabil di mesin lambat; belum pernah dijalankan di Windows.
- Pada balapan NISN, pesan galat pihak yang kalah adalah `unexpected_error` ("kemungkinan data duplikat"); perilaku lama, tidak diubah.
- Invarian `total = successful + rejected` tidak berlaku saat ditolak (sudah di addendum Contract).

### 6.8 Dampak FE
`POST /student-imports/preview` tanpa `rombel_id` kini 422; FE import (guru dan Super Admin) harus mengirim `rombel_id`, dan harus menampilkan hasil ditolak seluruhnya beserta `errors[]`. Belum ada tugas FE untuk ini; kapan FE diberi tahu adalah keputusan Anda.
