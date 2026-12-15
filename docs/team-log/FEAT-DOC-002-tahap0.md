# FEAT-DOC-002 tahap 0 — Log

**Status:** dokumen disalin dan patch siap diterapkan; belum diterapkan di repo pengguna, belum di-commit, belum di-push. Belum DONE. **PIC:** BE-5 · **Tanggal:** 15 Des 2026 · **Cabang:** `docs/feat-doc-002-addenda`, dari `origin/deploy/vercel-pilot` `e98fc26`. Hanya dokumen; tanpa kode, test, atau migrasi.

## Cakupan (keputusan Pemilik, 15 Des 2026)

Tahap 0 hanya memasukkan berkas yang **tidak ada di cabang mana pun** di GitHub. Berkas lain (kontrak Payment, SoT DF01-DF22, DS, AON, KARTU-02, `FEAT-*.md`) sudah ada di git pada cabangnya dan masuk lewat merge FEAT-INTEG-001; menyalinnya ke sini akan menimbulkan konflik add/add saat merge. Log `docs/team-log/FEAT-*.md` dan draf FEAT-TEST-001 tidak ikut. Contract v1.4 dan sisa FEAT-DOC-002 menunggu FEAT-RELEASE-001.

## Yang ditambahkan

| Berkas (`docs/addendum/`) | Ukuran | Keterangan |
|---|---|---|
| `API-Contract-v1.3-Addendum-FEAT-Premium.md` | 15.478 B | Byte-identik dengan lampiran pengguna (SHA-256 `2d9d9ec2…0cd75`). |
| `API-Contract-v1.3-Addendum-FEAT-QR-Cards-School.md` | 16.149 B | 15.712 B pertama byte-identik dengan lampiran (SHA-256 lampiran `78c52233…9d245`, diperiksa dengan `cmp -n`). Ditambah satu blok di akhir: "Revisi 15 Des 2026 (FEAT-QR-002)". Teks lain, termasuk bagian 1.4 asli, tidak diubah. |

Nama berkas memakai titik (`v1.3`), sama dengan rujukan di dokumen repo dan berkas addendum lain. Lampiran tiba bernama `v1_3` (garis bawah) dari proses unggah.

## Yang sudah ada di git (tidak disalin)

Addendum Payment, errata DB Payment, dan SoT DF01-DF22 di `feat/doc-003`; Auth-Me-School dan FEAT-SCHOOL-002 di `deploy/feat-school-002`; AON, KARTU-02, dan DS01-DS08 di `docs/feat-admin` (`7ba7550`); `FEAT-QR-001.md`, `FEAT-ADMIN-001..004.md`, `FEAT-PAY-001/002.md` di cabang masing-masing. Catatan untuk merge nanti: `FEAT-SCHOOL-001.md` ikut versi `deploy/feat-school-001-audit` (`1315891`); `FEAT-PAY-001.md` ikut versi `feat/pay-001` (`5beeba8`).

## Yang sengaja tidak dimasukkan

`DB-Design-v1_5-Errata-FEAT.md` (lampiran 1 Des) **usang**: tidak memuat `kabupaten`, menyatakan `kecamatan` tidak masuk `$fillable` (repo menyatakan sebaliknya), dan tanpa baris audit `school_kabupaten_update`. Errata yang benar disusun di FEAT-DOC-002 utama setelah FEAT-RELEASE-001, dari migrasi final dan addendum.

## Catatan rujukan pada blok revisi QR-002

Instruksi menyebut `docs/addendum/FEAT-QR-002.md`; berkas itu tidak ada di `deploy/feat-qr-002` (`e4f682c`). Commit itu mengubah `docs/addendum/FEAT-QR-001.md` dan menambah `docs/team-log/FEAT-QR-002.md`. Blok revisi merujuk kedua berkas itu. Bila Pemilik ingin rujukan lain, ubah satu kalimat di blok revisi.

## Pemeriksaan pembanding (bukan review independen)

| Butir | Hasil | Bukti |
|---|---|---|
| Kedua berkas belum ada di cabang mana pun | Sesuai | `git ls-tree -r` semua `origin/*`, 15 Des 2026: tidak ada nama `Addendum-FEAT-Premium` atau `Addendum-FEAT-QR-Cards`. |
| Premium byte-identik dengan lampiran | Sesuai | SHA-256 salinan sama dengan lampiran. |
| QR-Cards identik di luar blok tambahan | Sesuai | `cmp -n 15712` tanpa selisih. |
| Hanya dua berkas addendum dan log ini yang berubah | Sesuai | `git diff --cached --stat` terhadap `e98fc26`. |
| Rujukan `deploy/feat-qr-002` `e4f682c` | Sesuai | Commit ada; `FEAT-QR-001.md` memuat `data.rombel {id, name, grade_level}`. |

## STATUS EKSEKUSI

- Patch dibuat di sandbox dengan `git diff --cached --binary` terhadap `e98fc26`.
- `git apply --check --whitespace=error` pada worktree bersih `e98fc26` di sandbox: **lulus**.
- Diterapkan di komputer pengguna: **belum**. Commit dan push: **belum**.
- Tidak ada test yang relevan (hanya dokumen); tidak ada test yang dijalankan.
- Hasil sandbox hanya pembanding. Pemeriksaan pengguna: `git apply --check` pada checkout bersih, lalu periksa `git diff --stat`.
