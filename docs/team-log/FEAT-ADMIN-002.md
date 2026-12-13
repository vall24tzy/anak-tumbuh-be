# FEAT-ADMIN-002 — Log

**Status:** tahap pertama: kode, test, dan dokumen selesai; test lokal lulus (10 Des 2026). Tahap 002b (13 Des 2026): kode, test, dan dokumen selesai; test lokal lulus; probe performa BELUM TERUKUR; merge menunggu tanda tangan IMP-AON-01 dan pemeriksaan pembanding. **PIC:** Orang 1 (juga Pemilik) · **Tanggal:** 10 Des 2026 · **Cabang:** `deploy/feat-admin-002` dari `deploy/vercel-pilot` (e98fc26). **Dependensi:** SoT-Amendment-FEAT-ADMIN-DS01-DS08 (ditandatangani 10 Des 2026), bukti E7 dan E8 (selesai, `FEAT-ADMIN-002-bukti-E7-E8`).

## Dikerjakan

Super Admin create/import Student, status import terbuka untuk Super Admin (pemilik batch), audit `student_create` hanya untuk Super Admin, dan import all-or-nothing untuk Teacher dan Super Admin. Detail dan daftar perbedaan terhadap SoT: `docs/addendum/FEAT-ADMIN-002.md`.

## STATUS EKSEKUSI

**Hasil lokal (komputer pengembang, PHP 8.3.30), commit 4889a82:**

- `SuperAdminStudentCreateImportTest`: 13 passed (107 assertions), 13,18 dtk.
- Suite penuh `php artisan test`: 708 passed (4432 assertions), 233,55 dtk, 0 gagal.

**Pembanding di sandbox (bukan hasil sah):** 13 test baru passed; tanpa perubahan `app/` dan `routes/`, 13 dari 13 gagal; suite penuh 700 passed dan 8 gagal (`Deploy\TrustedProxies*Test`, `Security\EnforceHttpsTest`, lingkungan sandbox).

- BELUM terbukti: rollback pada koneksi PostgreSQL sungguhan di luar `RefreshDatabase` (test berjalan dalam transaksi test sehingga rollback diuji sebagai savepoint); waktu respons import 200 baris (semua baris valid tetap diproses saat ada kesalahan, ~0,6 dtk per baris); dua commit bersamaan; kegagalan di tengah commit (exception tak terduga) tidak diuji langsung.

## Keputusan teknis kecil (saya ambil)

Commit ditolak tetap HTTP 200 + `committed:false` (kontrak dan test lama tidak berubah); 422 `validation_failed` untuk rombel di Academic Year non-aktif; status batch `rejected`; all-or-nothing hanya di `StudentImportService` agar import guru tidak berubah.

## Tabel review (pemeriksaan pembanding oleh Claude; bukan review independen)

| #   | Pemeriksaan                                                                         | Hasil                                         |
| --- | ----------------------------------------------------------------------------------- | --------------------------------------------- |
| 1   | Teacher tidak berubah (scope, pesan galat, tanpa audit)                             |                                               |
| 2   | Headmaster dan Student 403 pada create dan keempat endpoint import                  |                                               |
| 3   | Super Admin tetap 403 pada PATCH, reset-password, inactive, graduate                |                                               |
| 4   | Scope Super Admin dari Rombel; AY non-aktif 422; cross_school_nisn dan F-53 berlaku |                                               |
| 5   | All-or-nothing: satu kesalahan = nol tersimpan (Student, User, assignment, audit)   |                                               |
| 6   | Semua kesalahan dilaporkan (row, field, code, message) dan terbaca lewat status     |                                               |
| 7   | Import guru (Headmaster) tidak berubah                                              |                                               |
| 8   | Dua test lama yang diubah hanya sebatas keputusan ini                               |                                               |
| 9   | Test lokal hijau                                                                    | Lulus: 708 passed (4432 assertions) di lokal. |

## Tahap 002b (13 Des 2026)

Preview menerima `rombel_id` wajib dan menjalankan semua aturan commit read-only; satu sumber aturan pendaftaran; K1 sama pada `POST /students`, preview, dan commit; pengujian AON untuk Teacher dan Super Admin; probe performa. Detail: `docs/addendum/FEAT-ADMIN-002.md` bagian 6.

### STATUS EKSEKUSI 002b

**Hasil lokal (komputer pengembang, PHP 8.3.30), basis 9298798 + patch 002b (belum di-commit saat angka ini diambil):**

- `StudentImportAllOrNothingTest`: 15 passed (196 assertions), 13,38 dtk.
- `StudentImportRealTransactionTest`: 5 passed (41 assertions), 16,54 dtk.
- `SuperAdminStudentCreateImportTest`: 13 passed (107 assertions), 8,76 dtk.
- `StudentImportPerfProbeTest` tanpa `RUN_PERF=1`: 2 skipped (BELUM TERUKUR).
- Suite penuh `php artisan test`: 728 passed, 2 skipped (4669 assertions), 286,11 dtk, 0 gagal.

**Belum terbukti / belum dijalankan:**
- Probe performa dengan `RUN_PERF=1` di Preview/Supabase: BELUM TERUKUR, tidak ada angka. OPEN-02 terbuka.
- Test transaksi nyata belum dijalankan di Preview/Supabase dan belum pernah di Windows (dijalankan lokal; driver DB lokal tidak dicatat di log ini).
- Hasil sandbox hanya pembanding dan tidak dipakai sebagai bukti.

**Keputusan Anda yang masih terbuka:** tanda tangan IMP-AON-01 (DRAF); OPEN-02; kapan FE diberi tahu soal `rombel_id` wajib pada preview dan hasil ditolak seluruhnya.

### Tabel review 002b (pemeriksaan pembanding oleh Claude; belum dikerjakan)

| #   | Pemeriksaan                                                                                     | Hasil |
| --- | ----------------------------------------------------------------------------------------------- | ----- |
| 1   | Preview read-only: tidak ada User, Student, QR, assignment, audit tersimpan                     |       |
| 2   | Paritas: kesalahan preview sama dengan commit (kode, kolom, nomor baris)                        |       |
| 3   | NISN kembar dalam file = `duplicate_assignment` pada baris kedua, sama di preview dan commit    |       |
| 4   | K1 sama pada `POST /students`, preview, commit (Teacher 403, Super Admin 422)                   |       |
| 5   | `ImportService` hanya ditambah; import guru tidak berubah                                       |       |
| 6   | Test lama yang diubah hanya menambah `rombel_id` pada panggilan preview                         |       |
| 7   | Probe performa dilewati bawaan dan tidak memuat angka                                           |       |
| 8   | Test lokal hijau                                                                                | Lulus: 728 passed, 2 skipped (4669 assertions) di lokal. |
