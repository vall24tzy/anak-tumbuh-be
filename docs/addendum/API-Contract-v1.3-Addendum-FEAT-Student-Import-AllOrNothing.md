# API Contract v1.3 — Addendum: Student Import all-or-nothing, preview, dan daftar siswa Super Admin (DISETUJUI 14 Des 2026)

**Tanggal:** 12 Des 2026 (diperbarui setelah audit) · **Status:** keputusan IMP-AON-01 dan Bagian 4 amandemen DISETUJUI Pemilik 14 Des 2026; bentuk respons commit DISAHKAN (K5); batas baris import 100 (OPEN-02, 14 Des 2026; lihat bagian 8). Kode: bagian 3 ada di cabang `deploy/feat-admin-002` (tahap 002b: preview dan K1 termasuk), bagian 6 di `deploy/feat-admin-004`; penurunan batas ke 100 = FEAT-ADMIN-002c; mengikuti `SoT-Amendment-FEAT-Import-Student-AllOrNothing.md` (IMP-AON-01). API Contract v1.3 FINAL **tidak ditulis ulang**; perubahan ini dicatat untuk v1.4 (FEAT-DOC-002).

**Sumber bentuk respons:** `docs/addendum/FEAT-ADMIN-002.md` di cabang `deploy/feat-admin-002` (9298798). Bentuk respons commit (bagian 3) mengikuti kode di cabang itu dan disahkan Pemilik (K5, 12 Des 2026); tidak ada test yang dijalankan untuk addendum ini. Bagian 4 sampai 7 adalah kontrak untuk pekerjaan yang belum dikerjakan (FEAT-ADMIN-002b dan FEAT-ADMIN-004).

## 1. Teks v1.3 yang digantikan untuk Student Import (histori dipertahankan)

| Letak | Teks lama | Berlaku sekarang |
|---|---|---|
| §2, prinsip "Partial success eksplisit untuk operasi massal" | "Student Import tidak all-or-nothing; valid rows diproses, invalid rows dilaporkan per-row (Dokumen v4.0 §6.2)." | Student Import all-or-nothing (IMP-AON-01). Prinsip partial tetap untuk Teacher Import. |
| §18, tabel Business Rules, baris terakhir | "Row lain valid meski ada row invalid → Row valid tetap diproses/commit (partial processing)." | Satu baris invalid menolak seluruh file; tidak ada data tersimpan. |
| §18, "Success Response — commit" (contoh 37 berhasil, 3 ditolak) | Contoh dengan `successful_rows` > 0 dan `rejected_rows` > 0 sekaligus | Tidak lagi mungkin untuk Student Import; lihat bagian 3. |
| §18, "Validation & Errors" | "Row-level error selalu masuk errors[] pada response 200, bukan menggagalkan keseluruhan request (partial processing …)" | Row-level error tetap masuk `errors[]` pada HTTP 200, tetapi **menggagalkan seluruh commit** (tidak ada data tersimpan). |
| §18 Revisi v1.3 (F-53) | "baris lain tetap diproses (partial processing)" dan "Partial processing … tidak berubah" | Digantikan untuk Student Import. |
| §28 "Alur", butir commit | "memproses row valid dan melaporkan row invalid" | Commit memproses **hanya bila seluruh baris valid**; selain itu menolak seluruhnya. |
| §28 "Partial Processing" | "Response selalu 200 untuk commit yang berhasil dieksekusi (meskipun sebagian row ditolak)" | Untuk Student Import: 200 juga untuk commit yang **ditolak seluruhnya** (lihat bagian 3). Kegagalan struktural file tetap 422. |
| §29 dan matriks jejak (baris "§6.2 Teacher import Student" dan "§6.2 Student Import validate/resolve/reject"), final checklist IMPORT | "Partial processing", "[x] Partial processing" | Student Import: all-or-nothing. Row-level error tetap. |

Tidak berubah: Teacher Import (`POST /teachers/import`, §15) tetap partial; batas 4 MB (D-29; sebelumnya 5 MB) dan **100 baris** (OPEN-02, 14 Des 2026; sebelumnya 200); `.xlsx` saja; 422 level file (F-34); pemrosesan sinkron (F-38); semua kode galat per baris.

## 2. Perilaku (Teacher dan Super Admin)

- Commit memeriksa **semua** baris agar seluruh kesalahan dilaporkan sekaligus (nomor baris, kolom, alasan).
- Bila ada satu kesalahan (struktural atau aturan bisnis) atau exception: transaksi di-rollback; tidak ada Student, akun, QR token, assignment, maupun data turunan lain yang tersimpan.
- Alur pengguna: perbaiki file → preview ulang → commit.
- Hak akses dan scope: tidak berubah (Teacher own active rombel; Super Admin global dengan `rombel_id` eksplisit; lihat addendum `FEAT-ADMIN-001/002` dan SoT DS).

## 3. Bentuk respons commit (DISAHKAN, K5)

`POST /student-imports/commit`, HTTP 200:

```json
{ "data": { "batch_id": 12, "committed": false, "total_rows": 40, "processed_rows": 40,
  "successful_rows": 0, "rejected_rows": 3,
  "errors": [ { "row": 5, "field": "nisn", "code": "duplicate_assignment", "message": "string" } ] } }
```

| Kondisi | `committed` | `successful_rows` | `rejected_rows` | `errors` |
|---|---|---|---|---|
| Seluruh baris valid | `true` | jumlah baris | `0` | kosong |
| Ada baris bermasalah | `false` | `0` | jumlah baris bermasalah | berurut nomor baris |

- `total_rows = successful_rows + rejected_rows` tidak berlaku saat ditolak.
- `GET /student-imports/status/{batchId}`: `status` bertambah satu nilai, `rejected` (ditolak seluruhnya; `errors` terbaca). Nilai lain: `done`, `failed`. Hanya pemilik batch (Teacher atau Super Admin) yang dapat membaca; selain itu 404.
- Teacher Import (guru): bentuk respons lama tidak berubah (partial).

## 4. Preview (FEAT-ADMIN-002b, keputusan 12 Des 2026)

`POST /student-imports/preview`, multipart: `file` (.xlsx, maks 4 MB (D-29), maks 100 baris) dan **`rombel_id` (wajib)**. Akses dan scope sama dengan commit (bagian 5).

- Menjalankan **semua aturan commit secara read-only** (tanpa menyimpan data, tanpa membuat akun): validasi struktural; `cross_school_nisn`; `nisn_conflicts_with_staff_username`; `duplicate_assignment`; `assignment_conflict`; NISN kembar dalam satu file (kode sama dengan yang dihasilkan commit).
- Commit tetap menjalankan ulang validasi dalam transaksi (race condition); preview yang lolos tidak menjamin commit lolos.
- Respons 200: field lama tetap (`total_rows`, `valid_count`, `invalid_count`, `invalid_rows`, `sample_valid`) ditambah `errors[]` (`row`, `field`, `code`, `message`; bentuk sama dengan commit) dan `can_commit` (`true` bila tidak ada kesalahan).
- Kegagalan level file tetap 422 (`import_file_unparseable`, `import_header_invalid`, `validation_failed`).

## 5. Aturan akses dan tahun ajaran (K1), berlaku pada `POST /students`, preview, dan commit

| Pemanggil | Kondisi | Hasil |
|---|---|---|
| Teacher | `rombel_id` bukan rombel aktifnya atau di luar kewenangan (termasuk rombel tahun ajaran tidak aktif) | 403 `forbidden` |
| Super Admin | `rombel_id` tidak ada | 422 `validation_failed` |
| Super Admin | tahun ajaran rombel tidak aktif | 422 `validation_failed` |
| Headmaster, Student | semua endpoint import dan create | 403 |

## 6. Daftar siswa Super Admin (FEAT-ADMIN-004, K2)

`GET /api/v1/students` (endpoint yang ada; tidak ada endpoint baru). Query baru **hanya berlaku untuk Super Admin**; untuk Headmaster, Teacher, dan Student parameter ini diabaikan dan hasil tidak berubah.

| Query | Aturan |
|---|---|
| `school_id` | integer, harus ada; siswa di sekolah itu |
| `rombel_id` | integer, harus ada; siswa dengan assignment `active` di rombel itu |
| `q` | 2 sampai 100 karakter; nama mengandung `q` (tanpa membedakan huruf besar kecil) atau NISN diawali `q` |
| `premium` | `active` atau `inactive`; status Premium efektif sekarang (aturan sama dengan `is_premium`) |
| `page`, `per_page` | seperti §7 (bawaan 20, maks 100) |

Filter digabung dengan AND. Nilai tidak valid: 422 `validation_failed`. Urutan tetap `id` naik. `meta.total` mengikuti filter.

Item = bentuk daftar yang ada (termasuk `is_premium`, `premium_until` efektif, `qr_regenerated_at`) ditambah, hanya untuk Super Admin:
- `premium_sources`: `{ "student": ISO|null, "rombel": ISO|null, "school": ISO|null }` (nilai mentah);
- `rombel`: `{ "id", "name", "grade_level", "academic_year_id" }` dari assignment `active` pada tahun ajaran aktif sekolahnya, atau `null`.

Rekomendasi implementasi (boleh ditinjau saat pengerjaan): kedua tambahan dihitung batch tanpa query per baris; bila tidak mungkin, `premium_sources` tetap hanya di `GET /students/{id}`.

## 7. Untuk API Contract v1.4

Ganti §2 (prinsip), §18 (termasuk batas 4 MB), §28, catatan F-53, matriks jejak, dan final checklist sesuai bagian 1; tambahkan bagian 3 sampai 6; perbarui §17 untuk `GET /students` Super Admin.

## 8. Batas baris import (OPEN-02, diputuskan Pemilik 14 Des 2026)

Batas baris per file turun dari 200 menjadi **100** pada §18 dan §28, untuk import Student dan import guru (satu konstanta `ImportService::MAX_ROWS`). File dengan lebih dari 100 baris: 422 `validation_failed` (perilaku sama seperti sebelumnya untuk batas 200; hanya angkanya yang berubah). Satu file hanya untuk satu rombel (`rombel_id` tunggal), sehingga 100 baris melebihi kebutuhan satu kelas. Waktu respons 100 baris diukur di Preview (FEAT-TEST-001). Pekerjaan kode: FEAT-ADMIN-002c.
