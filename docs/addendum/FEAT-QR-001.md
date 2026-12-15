# FEAT-QR-001 — Addendum implementasi: kartu QR sekelas

Status: implementasi Orang 1, 3 Des 2026. Dasar: SoT-Amendment-FEAT DF-03 s/d DF-07; Authorization Matrix v5.4 DRAF #70 (merujuk #62, #63); addendum FEAT-QR-Cards-School bagian 1 dan 3; addendum QR-001 dan INTEG-QR-001. Sifat: endpoint baru, tidak ada perubahan skema, tidak ada dependensi composer baru. Kontrak `POST /qr-tokens/{student_id}/regenerate` tidak berubah.

## 1. Endpoint

`POST /api/v1/rombels/{rombel_id}/qr-cards`. Middleware `jwt` lalu `role:teacher` lalu `throttle.qr-cards`. Tanpa body dan tanpa query; parameter apa pun diabaikan (tidak dibaca). Tidak ada mode "cetak ulang semua" (DF-04). Backend tidak membuat PDF (DF-03).

| Kondisi | Hasil |
|---|---|
| Teacher, rombel adalah own active rombel | 200 |
| Headmaster, Super Admin, Student | 403 `forbidden` |
| Tanpa token | 401 |
| Profil Teacher `inactive` | 403 untuk semua rombel, termasuk rombel sekolahnya |
| Rombel milik sekolah lain atau tidak ada | 404 `not_found`, respons identik (D-11) |
| Rombel sekolah sendiri tetapi bukan rombel aktif Teacher | 403 |
| `rombel_id` bukan angka | 404 dari routing |
| Lebih dari 5 permintaan per menit dari satu akun | 429 `rate_limit_exceeded` |

Pemeriksaan rombel mengikuti pola `HabitRecapService::resolveRombel()` (juga disalin per service di `HabitGuideService`).

## 2. Siswa yang diproses

`students.status = 'active'`, punya assignment `active` di rombel itu (Academic Year aktif terjamin oleh scope Teacher), dan `qr_tokens.regenerated_at IS NULL` (termasuk yang belum punya baris `qr_tokens`; barisnya dibuat). Yang sudah pernah punya QR dilewati dan dihitung di `meta.skipped_already_issued`; siswa `inactive` dan `graduated` tidak diproses dan tidak dihitung.

"Belum pernah punya QR" berarti belum pernah dicetak: baris `qr_tokens` dari `POST /students` berisi placeholder acak dengan `regenerated_at` NULL. Siswa lama yang QR-nya pernah diregenerasi (mis. saat uji coba) terlewat dan tercatat di `skipped_already_issued`; kartunya dibuat lewat regenerate satuan.

## 3. Respons 200

`data.rombel {id, name, grade_level}` (`grade_level` integer, sama dengan `rombels.grade_level`; FEAT-QR-002, 14 Des 2026), `data.school {id, name, kecamatan, kabupaten}` (kedua wilayah `null` bila belum diisi), `data.cards [{student_id, fullname, qr_payload}]` urut `fullname` lalu `id`, tanpa paginasi, `meta {total, skipped_already_issued}`. Tidak ada yang memenuhi syarat: 200 dengan `cards: []`. Header `Cache-Control` memuat `no-store` (dipasang endpoint ini sendiri; Symfony dapat menambah `private`).

**Pembaruan 14 Des 2026 (FEAT-QR-002; keputusan Pemilik, SoT-Amendment-FEAT-KARTU-02).** `data.rombel` kini memuat `grade_level` sesudah `name` (urutan `id`, `name`, `grade_level`) untuk Teacher dan Super Admin; FE menyusun label kartu \"Kelas {grade_level} · {name}\". Nilai diambil dari model rombel yang sudah dimuat: tanpa migrasi, tanpa endpoint baru, tanpa query tambahan (satu query ke `rombels` seperti sebelumnya, tidak bergantung jumlah siswa). Field dan urutan lain (`school`, `cards`, `meta`) tidak berubah. Kartu satuan (`POST /qr-tokens/{student_id}/regenerate`) tidak berubah; FE mengambil `grade_level` dari daftar rombel. Penomoran: pada addendum Contract kartu QR sekelas ini adalah bagian 1.4; pada berkas ini adalah bagian 3.

## 4. Perilaku penting

- **Satu sumber penerbitan token.** `QrTokenService::issueToken()` (baru) memuat inti penerbitan: buat token, `updateOrCreate`, tanda tangan payload. `regenerate()` memanggilnya dan kontraknya tidak berubah.
- **Satu transaksi (DF-05).** Kegagalan di tengah menggulung semuanya: tidak ada token berubah, respons 500 `internal_error`.
- **Audit setelah commit.** Satu baris `qr_regenerate` per siswa yang diterbitkan (`target_user_id` = users.id siswa), ditulis di luar transaksi: audit yang gagal di dalam transaksi PostgreSQL membuat transaksi berstatus aborted, jadi atomisitas tidak boleh bergantung pada try/catch audit. Request gagal tidak menulis audit. `AuditLogService`, `AuditLog`, dan `audit_logs` tidak disentuh.
- **Penguncian baris (keputusan di luar spesifikasi; disahkan Pemilik, SoT-Amendment bagian 8).** Baris siswa roster dikunci (`FOR UPDATE`, **urut id**, supaya tidak deadlock) dan kelayakan dibaca ULANG sesudah kunci didapat (bukan sebelumnya), supaya dua permintaan hampir bersamaan tidak menerbitkan token untuk siswa yang sama. Yang kedua melihat `regenerated_at` terisi dan melewatinya. Kunci dipegang sampai commit. `regenerate()` satuan tidak ikut mengunci, jadi regenerate satuan yang tepat bersamaan pada siswa yang sama dapat saling menimpa (tidak ditutup di sini). Efek samping: yang dikunci baris `students`, jadi `UPDATE students SET poin` oleh siswa yang sedang mengisi kebiasaan menunggu sebentar sampai transaksi kartu selesai. Dua koneksi paralel sungguhan tidak bisa diuji di dalam `RefreshDatabase`; yang dikunci test adalah urutan SQL (kunci sebelum `qr_tokens` dibaca ulang, urut id), ditambah uji manual sekali (lihat team log). Urutan `cards` (`fullname ASC`) mengikuti collation database; FE yang mengurutkan bila butuh urutan mutlak. Rincian dan keputusan: `docs/team-log/FEAT-QR-001.md`.
- **Limiter `qr-cards`.** 5 per menit per akun, kunci id user dari guard `api`. Memakai middleware khusus `ThrottleQrCards` (pola `ThrottlePasswordChange`), bukan `throttle:` bawaan yang berjalan sebelum `jwt` dan `role` dan jatuh ke satu bucket `anon`. Permintaan 401 dan 403 karena role tidak memakai kuota; permintaan yang lolos `jwt` dan `role` memakai kuota walau kemudian 403 atau 404 pada pemeriksaan rombel. Bucket terpisah dari `password-change`.
- **`qr_payload` adalah kredensial login.** Tidak ada `Log::` pada kode baru; test memeriksa log tidak memuatnya.

## 5. Keterbatasan yang diterima (DF-04)

Endpoint tidak idempoten. Token mentah tidak tersimpan (hanya hash), jadi panggilan kedua tidak bisa mengembalikan kartu yang sudah dibuat. Bila respons pertama tidak sampai ke klien padahal transaksi sudah commit, siswa-siswa itu kini berstatus "sudah pernah" dan tidak muncul lagi. Pemulihannya per siswa lewat `POST /qr-tokens/{student_id}/regenerate`. Konsekuensi untuk FE: tanpa retry otomatis, tombol tidak bisa ditekan dua kali, payload hanya di memori halaman.

## 6. Urutan merge

Cabang ini dibuat dari `deploy/feat-school-001` (commit 54e1637) karena respons memuat `school.kecamatan` dan `school.kabupaten`. Merge SESUDAH FEAT-SCHOOL-001; bila review FEAT-SCHOOL-001 menuntut perubahan, patch ini mungkin perlu rebase.
