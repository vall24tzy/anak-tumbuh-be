# FEAT-ADMIN-002: Super Admin create/import Student, status import, dan import all-or-nothing

**Tanggal:** 10 Des 2026 · **Dasar:** `SoT-Amendment-FEAT-ADMIN-DS01-DS08.md` (DS-02), keputusan pemilik 10 Des 2026 (penegasan di bawah), bukti `FEAT-ADMIN-002-bukti-E7-E8`. **Cabang:** `deploy/feat-admin-002` dari `deploy/vercel-pilot` (e98fc26). Perbedaan terhadap SoT hanya dicatat di bagian 5 (tidak ada SoT yang diubah).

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
- Alur pengguna: perbaiki file, Preview ulang, Commit. Commit selalu menegakkan aturan; Preview tetap hanya validasi struktural (tidak menjalankan aturan bisnis), sehingga kesalahan bisnis (mis. duplikat assignment) baru terlihat di Commit.
- Import guru (Headmaster, `ImportService::generate()`) **tidak berubah** dan masih partial. `ImportService` hanya mendapat metode publik `validate()`.

## 3. Kode
`routes/v1/student.php`; `StudentService` (`createScope()` baru, `store(array, bool $deferAudit)`, audit Super Admin); `StudentImportService` (`assertOwnActiveRombel()` cabang Super Admin, `commit()` all-or-nothing, `normalizeResult()` dihapus karena tidak terpakai); `StudentImportController` (status batch, komentar); `ImportService::validate()`.

## 4. Test
`SuperAdminStudentCreateImportTest` (13 test). Dua test lama diubah: `StudentImportTest::headmaster_tidak_bisa_akses_endpoint_import_403` (pengguna Super Admin diganti Headmaster; 403 tetap) dan `StudentNisnStaffCollisionTest::import_baris_bentrok_staf_..._seluruh_import_ditolak` (asersi partial diganti all-or-nothing). Tanpa perubahan kode, 13 test baru gagal semua.

## 5. Catatan perbedaan terhadap SoT (tidak diubah, untuk ditinjau)
1. **Dokumen Keputusan v4.0 §6.2, §13, §14 dan API Contract §3, §18, §28 menetapkan partial processing** (baris valid diproses, invalid dilewati). All-or-nothing adalah keputusan pemilik 10 Des 2026 dan bertentangan dengan SoT tertinggi; Authorization Matrix #26-#31 (import) tidak diperiksa.
2. Bentuk respons: field `committed` baru; invarian `total = successful + rejected` tidak berlaku saat ditolak.
3. DS bagian 3 menulis "tidak ada aksi audit baru"; `student_create` adalah action baru (keputusan pemilik A).
4. DS 2.1 tidak menyebut `status/{batchId}`; dibuka untuk Super Admin atas penegasan pemilik.
5. Kode 422 untuk rombel di Academic Year non-aktif tidak disebut DS; dipilih `validation_failed`.
6. Import guru oleh Headmaster tetap partial, jadi dua jenis import berperilaku berbeda.
7. Kolom `entity_*` (AUDIT-001) belum ada di basis cabang; audit `student_create` memakai `AuditLogService` apa adanya.
