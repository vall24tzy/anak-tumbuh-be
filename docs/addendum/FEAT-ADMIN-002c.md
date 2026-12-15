# FEAT-ADMIN-002c: batas baris import menjadi 100

**Tanggal:** 14 Des 2026 · **Dasar:** OPEN-02 (keputusan Pemilik, 14 Des 2026). **Cabang:** `deploy/feat-admin-002c` dari `deploy/feat-admin-002` (7fd0fd8). Tanpa migration, endpoint, atau dependensi composer.

## Perubahan
Batas baris per file import turun dari **200 menjadi 100**, untuk import Student dan import guru, lewat satu konstanta `ImportService::MAX_ROWS`. Satu file hanya untuk satu rombel (tidak berubah: `rombel_id` per request).

| Jumlah baris | Import Student (preview dan commit) | Import guru (commit) |
|---|---|---|
| 100 | diterima | diterima |
| 101 | 422 `validation_failed`, tidak ada data tersimpan | 422 `validation_failed`, tidak ada data tersimpan |

Import guru tidak punya endpoint preview. Pesan galat memakai konstanta yang sama sehingga otomatis menyebut 100. Preview, commit, all-or-nothing, K1, dan audit tidak berubah.

Teks "200 baris" pada dokumen lama (termasuk `API-Contract-v1.2-Errata-Stage5.md` §18/§28 dan addendum DEPLOY-*) dibaca sebagai riwayat.

## Test yang diubah
Hanya test yang bergantung pada batas; yang diganti jumlah baris dan nama test, bukan yang diperiksa.

| Berkas | Perubahan |
|---|---|
| `ImportSynchronousTest` | guru 101 → 90, 150 → 99, 120 → 100 baris; Student 101 → 100 (tepat di batas) |
| `RandomSecretCostTest` | 150 → 50, 200 → 100 baris |
| `StudentImportAllOrNothingTest` | 201 → 101 baris; ditambah preview 100 baris diterima dan kode `validation_failed` |
| `StudentImportPerfProbeTest` | 200 → 100 baris |
| `ImportFileSizeLimitTest` | komentar saja |

Test 101, 120, 150, dan 200 baris harus diubah karena seluruhnya kini di atas batas.

## Tindak lanjut di luar task ini
- `docs/postman/TEST-002.postman_collection.json` folder 14 (14.01 = 200 baris, 14.02 = 201 baris), `generate_test_files.py`, `TEST-002-manual-checks.md`, dan request 10.13 (pesan menyebut 200) perlu diperbarui ke 100/101 sebelum TEST-001 dijalankan. Periksa juga `docs/testing/TEST-001-ANAKTUMBUH-Postman-Collection.json`.
- `docs/ops/import-timeout.md` dan `docs/ops/verify-supabase.md` masih menyebut 200.
- Contract v1.4 (FEAT-DOC-002) dan Tugas FE: batas 100.
