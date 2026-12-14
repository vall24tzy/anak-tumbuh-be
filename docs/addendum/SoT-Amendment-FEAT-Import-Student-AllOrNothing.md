# SoT-Amendment-FEAT-Import-Student-AllOrNothing (DISETUJUI Pemilik, 14 Des 2026)

**Tanggal:** 12 Des 2026 · **Keputusan:** IMP-AON-01 (dinyatakan Pemilik, percakapan 12 Des 2026) · **Status:** DISETUJUI dan dicatat 14 Des 2026 (bagian 7); keputusan dinyatakan Pemilik 12 Des 2026, diperbarui 12 Des 2026 setelah audit (bagian 4 dan 5) dan verifikasi silang (bagian 2 dan 3: butir v4.0 §6.2, batas 4 MB, aturan audit); 14 Des 2026: Bagian 4 (butir 1 sampai 5) disetujui tanpa perubahan nilai dan OPEN-02 diputuskan 100 baris (bagian 5 dan 7). Dokumen ini bukan izin merge, deploy, atau rilis Production.

**Penempatan (usulan):** cabang `docs/feat-admin` (K6: dokumen fitur Super Admin di cabang sendiri). Penempatan akhir ditentukan Pemilik.

**Sifat dokumen:** amandemen yang **secara eksplisit menggantikan** keputusan *partial processing* untuk import Student. Teks lama pada dokumen lain **tidak dihapus dan tidak diedit**; ia dibaca sebagai riwayat dan, untuk Student Import, digantikan oleh bagian 1 sejak dokumen ini disetujui (14 Des 2026).

## 1. Keputusan (IMP-AON-01)

Import Student memakai **all-or-nothing**, berlaku untuk **Teacher dan Super Admin**.

| Hal | Keputusan |
|---|---|
| Cakupan | Import Student (`POST /student-imports/preview` dan `POST /student-imports/commit`) oleh Teacher (own active rombel) dan Super Admin (global, `rombel_id` eksplisit; DS-02). |
| Aturan inti | Bila **satu atau lebih** baris tidak valid, **tidak ada data yang dimasukkan**. Tidak ada Student baru, Student Class Assignment baru, maupun data turunan lain yang tersimpan dari file itu. |
| Laporan kesalahan | Seluruh kesalahan ditampilkan, masing-masing dengan **nomor baris, kolom, dan alasan**. |
| Perbaikan | Pengguna memperbaiki file, lalu melakukan **preview ulang**. |
| Commit | Commit **hanya boleh** berhasil bila **seluruh baris valid**. Server tetap menjalankan ulang seluruh validasi authorization dan aturan bisnis saat commit (Contract §18 dan §28 tidak berubah dalam hal ini). |
| Commit gagal | Bila proses commit gagal, **seluruh transaksi database di-rollback**. |
| Hak akses dan batas cakupan | **Tidak berubah.** Teacher tetap own active rombel; Super Admin tetap global dengan `rombel_id` eksplisit dan Academic Year aktif sekolah rombel itu (DS-02). Headmaster dan Student tetap tidak berhak. Keduanya tetap terpisah. |

## 2. Yang digantikan (riwayat dipertahankan)

Teks berikut **tidak diedit**. Untuk Student Import, ia digantikan oleh bagian 1.

| Sumber | Teks lama | Keterangan |
|---|---|---|
| Dokumen Keputusan v4.0 §6.2 (Student Import) | "Partial processing: valid rows diproses/commit; invalid rows skip + report alasan." | Digantikan. |
| Dokumen Keputusan v4.0 §6.2 (Student Import, butir lain pada bagian yang sama) | "Sebagian row invalid tidak menggagalkan seluruh import." | Digantikan untuk Student Import: satu baris invalid menolak seluruh file (bagian 1). Butir ini bertentangan langsung dengan all-or-nothing, jadi dicatat eksplisit. |
| Dokumen Keputusan v4.0 §10 | "FE import: menerima partial result dan row error." | FE menerima hasil ditolak seluruhnya beserta daftar kesalahan baris. |
| Dokumen Keputusan v4.0 §13 | "Import partial processing + row-level error report." | Digantikan; laporan kesalahan per baris tetap berlaku. |
| Dokumen Keputusan v4.0 §14 | "Partial import + error reporting." | Test minimum: all-or-nothing dan rollback. |
| Dokumen Keputusan v4.0 §15 | "Partial import diuji." | Definition of Done mengikuti bagian 1. |
| Dokumen Keputusan v4.0, tabel perubahan Task Board, baris Student Import | "…partial processing; duplicate/conflict reject." | Kata "partial processing" digantikan; "duplicate/conflict reject" tetap (akibatnya: file ditolak seluruhnya). |
| SoT-Amendment-FEAT-ADMIN-DS01-DS08 bagian 2.1 | "Semua aturan bisnis import (… partial processing) tidak berubah." | Hanya kata "partial processing" yang digantikan. Hak akses Super Admin pada DS-02 tidak berubah. |
| API Contract v1.3 §2 (prinsip), §18, §28, catatan F-53, matriks jejak, final checklist | "Student Import tidak all-or-nothing", "Partial processing", dan sejenisnya | Dirinci di `API-Contract-v1.3-Addendum-FEAT-Student-Import-AllOrNothing.md`. |
| Authorization Matrix v5.4 DRAF_2 | #26 sampai #31, Business Rules C8 dan C10, Final Checklist C13 | Disesuaikan di berkas Matrix dengan nilai lama dicatat. |
| SoT-Amendment-FEAT-ADMIN-DS01-DS08 bagian 3 (baris Audit) | "Audit: tidak ada aksi baru; aktor Super Admin tercatat pada `qr_regenerate` yang sudah ada." | Tetap benar untuk kartu QR dan regenerate. Untuk **create dan import Student oleh Super Admin**, digantikan oleh bagian 4 butir 1: aksi baru `student_create`. Catatan E7 pada DS (apakah create dan import siswa menulis jejak audit) dijawab oleh butir itu. |

Keputusan Pemilik pada Dokumen Keputusan v4.0 §6.2 **tidak dibalik secara diam-diam**: pembalikannya dicatat di dokumen ini.

## 3. Yang tidak berubah

- **Import guru** (`POST /teachers/import`, Headmaster) tidak termasuk keputusan ini dan tetap partial.
- Hak akses dan scope seluruh role (bagian 1, baris terakhir). Matrix #29 dan #30 tidak berubah haknya.
- Aturan bisnis per baris dan kode galatnya: NISN baru = create; NISN existing = reuse; `duplicate_assignment`, `assignment_conflict`, `unknown_rombel`, `nisn_conflicts_with_staff_username`. Yang berubah hanya **akibatnya**: satu baris bermasalah menolak seluruh file.
- Format dan batas file: `.xlsx`, 4 MB (D-29; sebelumnya 5 MB), **100 baris** (OPEN-02, diputuskan 14 Des 2026; sebelumnya 200; satu konstanta bersama `ImportService::MAX_ROWS`, jadi berlaku juga untuk import guru); kegagalan level file tetap 422 (`import_file_unparseable`, `import_header_invalid`, `validation_failed`).
- Pemrosesan sinkron (F-38).

## 4. Keputusan tambahan Pemilik (12 Des 2026, setelah audit)

Dinyatakan Pemilik; bukan perubahan atas bagian 1.

| # | Hal | Keputusan |
|---|---|---|
| 1 | Aksi audit `student_create` | Memakai mekanisme audit yang sudah ada (`AuditLogService`, non-blocking). Kegagalan audit tidak menggagalkan pembuatan siswa. Hanya aksi Super Admin; pada import ditulis setelah commit batch. |
| 2 | Preview import | Memvalidasi struktur dan business rules semaksimal mungkin (read-only). Commit mengulang validasi penting di dalam transaksi (menutup balapan data). |
| 3 | Status dan hasil import | Super Admin hanya dapat melihat status dan hasil import miliknya sendiri (batch milik orang lain = 404). |
| 4 | K1, aturan tahun ajaran | Teacher: rombel di luar kewenangannya (termasuk bukan rombel aktifnya) = 403. Super Admin: rombel tidak ada atau tahun ajaran rombel tidak aktif = 422 `validation_failed`. |
| 5 | K5, bentuk respons | `committed` dan status batch `rejected` mengikuti implementasi (lihat addendum Contract). Import tetap all-or-nothing untuk Teacher dan Super Admin. |

Akibat yang perlu diketahui (bukan keputusan baru): bentrok NISN dengan username staf (F-53) tidak terdeteksi oleh preview versi lama; setelah preview menjalankan business rules (butir 2), kasus itu ikut terdeteksi di preview, dan commit tetap menolak seluruh file bila ada.

## 5. Hal terbuka (diperbarui 14 Des 2026)

| Hal | Keputusan |
|---|---|
| OPEN-02: batas baris import | **DIPUTUSKAN 14 Des 2026: 100 baris** (menggantikan 200 untuk import Student dan import guru). Alasan: satu file hanya untuk satu rombel dan batasnya soal waktu respons (import berjalan sinkron). Waktu respons 100 baris tetap harus diukur di Preview (FEAT-TEST-001). Perubahan kode: FEAT-ADMIN-002c. |

Tidak ada hal terbuka lain yang menahan pengerjaan.

## 6. Dampak pada task

- **FEAT-ADMIN-002:** acuan AC bertambah (all-or-nothing, rollback, seluruh kesalahan dilaporkan; tahap ADMIN-002b: preview business rules, K1, pengujian AON/rollback/performa). Butir 1 pada "Catatan perbedaan terhadap SoT" di `FEAT-ADMIN-002.md` terselesaikan oleh amandemen ini setelah ditandatangani; teks addendum itu tidak diedit.
- **FEAT-TEST-001:** uji all-or-nothing dan rollback untuk Teacher dan Super Admin.
- **FE (aplikasi import guru dan Super Admin):** perilaku hasil import berubah (ditolak seluruhnya). Belum ada tugas FE untuk ini di Tugas FE v1.9; perlu diputuskan kapan FE diberi tahu (setelah kontrak disahkan).

## 7. Persetujuan

| Keputusan | Disetujui oleh | Tanggal |
|---|---|---|
| IMP-AON-01 (bagian 1); penggantian teks pada bagian 2 | Faisal Nisrina (Pemilik) | 14 Des 2026 |
| Bagian 4 (butir 1 sampai 5): disetujui, dinyatakan 12 Des 2026, dicatat 14 Des 2026 | Faisal Nisrina (Pemilik) | 14 Des 2026 |
| OPEN-02: batas baris import 100 (bagian 5) | Faisal Nisrina (Pemilik) | 14 Des 2026 |

Persetujuan dinyatakan Pemilik secara tertulis pada percakapan 14 Des 2026 dan dicatat ke berkas ini atas instruksinya (mekanisme yang sama dengan `SoT-Amendment-FEAT-ADMIN-DS01-DS08.md` bagian 7). Tanda tangan tidak mengubah isi keputusan; Pemilik menyatakan bagian 1 dan Bagian 4 tidak perlu dibahas ulang.
