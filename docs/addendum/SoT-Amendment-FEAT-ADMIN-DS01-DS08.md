# SoT-Amendment-FEAT-ADMIN-DS01-DS08 (ditandatangani Pemilik 10 Des 2026)

**Revisi v2 (9 Des 2026, Peninjau), cabang (K6): `docs/feat-admin`.** Memuat jawaban Pemilik atas K4 dan klarifikasinya, persetujuan DS-06 dan DS-07, pencatatan eksplisit pembalikan keputusan FINAL (bagian 3a), dan daftar informasi yang belum terverifikasi (bagian 5a). Ditandatangani Pemilik 10 Des 2026; penandatanganan ini bukan izin merge atau rilis Production.

**Koreksi redaksi (12 Des 2026, bukan keputusan baru; tanda tangan dan status dokumen ini tidak berubah):** dua kalimat tentang akses Teacher ke rombel lain pada tabel bagian 2.1 (baris `POST /rombels/{rombel_id}/qr-cards`) dan bagian 4 ditulis "tetap 404 identik" untuk semua rombel lain. Aturan yang sudah berlaku dan diimplementasikan sejak FEAT-QR-001 membedakan dua kasus: rombel sekolah lain atau tidak ada = 404 identik; rombel lain di sekolah yang sama (bukan rombel aktif Teacher) = 403. Dua kalimat itu diperbaiki di tempat dan teks semula dicantumkan dalam tanda kurung siku "[Koreksi redaksi 12 Des 2026: semula ...]".

**Tanggal draf:** 8 Des 2026 · **Pemilik project:** Faisal Nisrina (Pemilik = Orang 2; juga Super Admin yang menjalankan fitur ini) · **Persetujuan:** hanya Pemilik (DF-02) · **Posisi dalam hierarki:** sejajar `SoT-Amendment-FEAT-DF01-DF22.md`. Dokumen ini hanya mengubah hal yang disebut di bagian 3; semua keputusan DF-xx lain tetap berlaku.

Berkas ini mencatat **fitur tambahan Super Admin**: Pemilik, sebagai Super Admin, membantu sekolah mana pun (dan memudahkan pemasaran) dengan memasukkan atau mengimpor siswa, menerbitkan kartu QR per kelas, dan mencetak ulang kartu yang hilang. Dibuat sebagai dokumen baru agar jelas bahwa ini fitur baru yang resmi dan dibicarakan dengan Pemilik, bukan koreksi diam-diam atas DF-xx. Perubahan kontrak ditulis **di berkas ini juga** (bagian 2) supaya task dapat dikerjakan tanpa addendum terpisah.

## 1. Keputusan (dijawab Pemilik 8 Des 2026; ditandatangani Pemilik 10 Des 2026)

| ID | Keputusan | Sumber |
|---|---|---|
| DS-01 | Tujuan: Super Admin menerbitkan QR pertama kali per kelas **dan** mencetak ulang kartu yang hilang, untuk sekolah mana pun. | Jawaban 1 |
| DS-02 | Super Admin boleh **membuat dan mengimpor siswa** ke rombel sekolah mana pun. Hanya itu: Super Admin tidak mendapat hak mengubah data siswa, memindah kelas, menonaktifkan, meluluskan, atau mereset password siswa. **Membalik keputusan FINAL sebelumnya (bagian 3a).** | Jawaban 2; K4 |
| DS-03 | QR memakai **endpoint yang sudah ada**; Super Admin ditambahkan sebagai role berwenang (global): `POST /rombels/{rombel_id}/qr-cards` dan `POST /qr-tokens/{student_id}/regenerate`. Tidak ada endpoint QR baru. | Jawaban 3 |
| DS-04 | "Cetak ulang" berarti **per siswa** (kartu hilang) lewat regenerate satuan. **Tidak ada mode cetak ulang seluruh kelas** (DF-04 tetap). Dikonfirmasi Pemilik (klarifikasi K4). | Jawaban 1, DF-04, K4 |
| DS-05 | Pemilik (Super Admin) yang **mencetak dan menyerahkan kartu** ke sekolah. Kartu hanya tampil saat dibuat (token mentah tidak disimpan). Akibat yang diterima: guru yang menekan "Buat kartu sekelas" sesudahnya menerima kartu kosong dan siswa tampil "sudah pernah dibuat"; guru tidak dapat mengambil ulang kartu tanpa membatalkan QR siswa lewat regenerate satuan. | Jawaban 4 |
| DS-06 | Daftar kelas untuk Super Admin diperkaya: nama guru kelas, jumlah siswa, dan jumlah siswa yang belum punya kartu. Alur layar: sekolah, lalu daftar kelas (guru sebagai keterangan), lalu buat kartu. **Disetujui Pemilik.** Hanya untuk melihat informasi itu; bukan kewenangan mengubah kelas atau data siswa. | Alur yang dibicarakan; DS-06 disetujui |
| DS-07 | Super Admin boleh melihat `qr_regenerated_at` pada `GET /students` (agar tahu siapa yang sudah punya kartu). **Disetujui Pemilik; hanya melihat nilainya.** Tidak berarti Super Admin boleh mengambil token QR lama atau mencetak ulang QR seluruh kelas; regenerate tetap per siswa. | DS-07 disetujui |
| DS-08 | Waktu: **sebelum go-live**. Fitur masuk commit akhir yang ditandatangani SECURITY-001 dan masuk uji FEAT-TEST-001. | Jawaban 5 |

## 2. Perubahan kontrak (acuan pengerjaan)

Prinsip: **hanya otorisasi yang melebar**; bentuk request dan response tidak berubah, kecuali satu penambahan (bagian 2.3). Super Admin bertindak global (tanpa batas sekolah). Target selalu eksplisit lewat `rombel_id` atau `student_id` yang sudah ada pada request.

### 2.1 Endpoint yang melebar ke Super Admin

| Endpoint | Sebelum | Sesudah | Catatan |
|---|---|---|---|
| `POST /rombels/{rombel_id}/qr-cards` | Teacher own active rombel | Teacher (own, tetap) **+ Super Admin (global)** | Rombel tidak ada: 404. Teacher: rombel sekolah lain atau tidak ada tetap 404 identik; rombel lain di sekolah yang sama (bukan rombel aktif Teacher) tetap 403 `forbidden` [Koreksi redaksi 12 Des 2026: semula "Teacher ke rombel lain: tetap 404 identik."]. Headmaster dan Student: tetap 403. Throttle 5 per menit per akun tetap. Respons identik (termasuk `data.school`). Audit `qr_regenerate` per siswa, aktor Super Admin. |
| `POST /qr-tokens/{student_id}/regenerate` | Teacher own active rombel | Teacher (own, tetap) **+ Super Admin (global)** | Siswa tidak ada: 404. Audit `qr_regenerate`, aktor Super Admin. Regenerate satuan tetap tidak ikut kunci kartu sekelas (sudah diterima di SoT FEAT bagian 8). |
| `POST /students` | Teacher only | Teacher (own) **+ Super Admin (global)** | Body sudah memuat `rombel_id`. Super Admin boleh ke rombel mana pun yang ada pada Academic Year aktif sekolahnya. |
| `POST /student-imports/preview`, `POST /student-imports/commit`, `GET /student-imports/template` | Teacher only | Teacher (own) **+ Super Admin (global)** | Request sama (`file` + `rombel_id`). Semua aturan bisnis import (NISN, duplicate_assignment, assignment_conflict, unknown_rombel, partial processing) **tidak berubah**. |
| `GET /students` (field `qr_regenerated_at`) | hanya Teacher | Teacher **+ Super Admin** | Daftar saja (bukan `GET /students/{id}`). Bentuk nilai sama: ISO 8601 UTC dengan `Z`, `null` bila belum pernah. |

Yang **tidak** berubah: Headmaster dan Student tetap tidak punya hak di endpoint di atas; `PATCH /students/{id}`, class assignment, `inactive`, `graduate`, `reset-password` tetap Teacher only (DS-02).

### 2.2 Aturan yang ditegaskan

- Super Admin yang membuat atau mengimpor siswa tunduk pada **validasi yang sama** dengan Teacher: rombel harus ada di Master Rombel dan Academic Year aktif sekolahnya. Rombel yang tidak memenuhi: ditolak seperti sekarang (`unknown_rombel` pada import; 404 atau 422 sesuai kontrak §17 pada create).
- Hak Create/Import Student **tidak** diberikan ke Headmaster. Kontrak v1.3 §17 menulis "Headmaster dan Super Admin tidak memiliki endpoint Create/Import Student": kalimat ini **diganti** menjadi "hanya Headmaster yang tidak memiliki".
- Kartu sekelas tetap hanya untuk siswa aktif yang belum pernah punya QR (DF-04). Perilaku kunci baris, audit setelah commit, dan `no-store` mengikuti SoT FEAT bagian 8.

### 2.3 Perubahan isi: `GET /schools/{school_id}/rombels` (Super Admin)

Item bertambah tiga field; tiga field lain dan urutan tidak berubah.

```json
{ "id": 12, "name": "5A", "grade_level": 5, "academic_year_id": 3, "premium_until": null,
  "wali_kelas": [ { "id": 7, "name": "Bu Rina" } ],
  "student_count": 38, "qr_pending_count": 38 }
```

- `wali_kelas`: array guru dengan assignment aktif pada rombel itu (dari `teacher_class_assignments`); `[]` bila belum ada. Urut nama lalu `id`.
- `student_count`: siswa dengan assignment aktif di rombel itu pada tahun ajarannya.
- `qr_pending_count`: bagian dari `student_count` yang berstatus active dan belum pernah punya QR (`qr_regenerated_at` null); sama dengan jumlah kartu yang akan dibuat endpoint kelas.
- Jumlah query tetap (tidak per baris). Endpoint tetap khusus Super Admin dan hanya baca; Matrix #16 tidak berubah.

## 3. Dampak ke sumber kebenaran lain

**DF-xx yang diubah:**
- DF-07: "Teacher di rombelnya saja" menjadi "Teacher di rombelnya, dan Super Admin global".
- DF-04: tidak berubah (tetap tanpa cetak ulang semua); regenerate satuan kini juga untuk Super Admin.

**Authorization Matrix (diubah oleh Peninjau setelah revisi FEAT-DOC-003 selesai, agar tidak bentrok):**

| Baris | Perubahan |
|---|---|
| #7 Student Create, #8 Student Import | Super Admin: ALLOW (global). |
| #26, #27, #28, #31 (Student Import: validasi NISN, resolve rombel, create/reuse, partial processing) | Super Admin: ALLOW. #29 dan #30 tidak berubah. |
| #69 View QR Regenerated At | Super Admin: ALLOW. |
| #70 Generate Class QR Cards | Super Admin: ALLOW (global). |
| Baris baru | `Student QR | Regenerate (satuan)`: Super Admin ALLOW, Teacher ALLOW own, Headmaster dan Student DENY. Sebelumnya regenerate hanya menumpang pada scope reset-password (#50). |
| Baris baru | `Rombel (daftar kaya)`: field tambahan #74. |
| #16 Master Rombel View | **Tidak berubah** (Super Admin tetap DENY). |
| Role Summary Super Admin | Hapus pembatasan Create/Import Student; tambah kemampuan QR kelas dan regenerate. |

**API Contract:** digabung ke v1.4 saat rilis (bagian 2 di atas). **DB Design:** tidak ada perubahan skema. **Audit:** tidak ada aksi baru; aktor Super Admin tercatat pada `qr_regenerate` yang sudah ada.

## 3a. Pembalikan keputusan FINAL (dicatat eksplisit; bukan perubahan diam-diam)

**DS-02 membalik keputusan FINAL berikut:**

| Sumber | Isi yang final sebelumnya | Menjadi |
|---|---|---|
| Authorization Matrix v5.3 FINAL dan v5.4 (#7 Student Create, #8 Student Import) | Hanya Teacher (own active rombel); Super Admin DENY | Teacher (own) dan Super Admin (global) |
| Matrix #26, #27, #28, #31 (sub-aturan Student Import) | Hanya Teacher | Teacher dan Super Admin |
| Role Summary Super Admin | Tidak boleh membuat atau mengimpor siswa | Boleh membuat dan mengimpor siswa; tetap tidak boleh mengubah, memindah kelas, menonaktifkan, meluluskan, mereset password |
| API Contract v1.3 §17 | Kalimat "Headmaster dan Super Admin tidak memiliki endpoint Create/Import Student" | Hanya Headmaster yang tidak memilikinya |
| DF-07 | Kartu sekelas: Teacher di rombelnya saja | Teacher di rombelnya dan Super Admin (global) |

**Alasan lama:** pembatasan lingkup ke guru kelasnya. **Alasan baru:** Pemilik, sebagai Super Admin, membantu sekolah yang butuh bantuan dan memudahkan pemasaran. **Risiko yang diterima Pemilik:** Super Admin menulis data siswa di luar pengawasan guru; mitigasinya validasi yang sama dengan Teacher, larangan mengubah, memindah, menonaktifkan, meluluskan, dan mereset password, serta jejak audit (kelengkapan audit create/import belum terverifikasi: lihat bagian 5a).

**Wajib dicatat di:** dokumen ini, Authorization Matrix (baris di bagian 3), dan API Contract v1.4 (kalimat §17). **Tidak boleh** dilakukan hanya pada kode.

## 4. Task terdampak (usulan; masuk Task Board v2.0)

| Task | PIC (usulan) | Isi | Dasar cabang |
|---|---|---|---|
| FEAT-ADMIN-001 | Orang 1 | Super Admin pada `qr-cards`, `regenerate` satuan, dan `qr_regenerated_at` (bagian 2.1) | `deploy/feat-qr-001` |
| FEAT-ADMIN-002 | Orang 2 / Pelaksana | Super Admin pada `POST /students` dan tiga endpoint import (bagian 2.1, 2.2) | `deploy/vercel-pilot` |
| FEAT-ADMIN-003 | Orang 2 / Pelaksana | Daftar kelas diperkaya (bagian 2.3) | `feat/prem-001` |
| FE-ADMIN-001..003 | Tim FE | Layar Super Admin: pilih sekolah, daftar kelas, buat kartu dan cetak (komponen kartu yang sama), tambah dan impor siswa, cetak ulang satuan | setelah kontrak ini disahkan |
| FEAT-TEST-001 | Bersama | Tambah kasus Super Admin (hak, scope global, role lain 403, kartu kosong untuk siswa yang sudah punya) | setelah merge |

Pengujian wajib per task: Super Admin boleh dan hasilnya sama dengan Teacher; Headmaster dan Student 403; Teacher scope **tidak berubah** (rombel sekolah lain atau tidak ada tetap 404 identik; rombel lain di sekolah yang sama tetap 403) [Koreksi redaksi 12 Des 2026: semula "rombel lain tetap 404 identik"]; aktor audit Super Admin; test lama tetap hijau tanpa mengubah asersi.

## 5. Prasyarat non-kode

Super Admin memegang kredensial login anak SD dari banyak sekolah (kartu QR). Tidak dilarang, tetapi perlu: dasar persetujuan sekolah yang dicatat di luar sistem (masuk lingkup FEAT-LEGAL-001 dan kebijakan privasi), dan audit yang sudah mencatat pelaku setiap penerbitan. Bukan pekerjaan kode dan tidak menahan pengerjaan task di atas.

## 5a. Informasi yang belum terverifikasi

- **Audit create/import siswa (E7, Orang 1).** Bagian 3 menulis "tidak ada aksi audit baru"; itu hanya terbukti untuk `qr_regenerate`. Belum diperiksa apakah create dan import siswa sudah menulis jejak audit. Bila belum ada, tindakan Super Admin pada siswa tidak meninggalkan jejak; kelanjutannya diputuskan pada task FEAT-ADMIN-002.
- **Asal sekolah pada create/import (E8, Orang 1).** Klaim "hanya otorisasi yang melebar" berasal dari kontrak (body memuat `rombel_id`), belum dari kode. Bila kode menurunkan sekolah dari profil guru, FEAT-ADMIN-002 lebih besar dari perkiraan.
- **Limiter global regenerate dan `TRUSTED_PROXIES` (E4, Orang 2).**
- **Waktu respons kartu sekelas untuk rombel besar di Supabase:** belum diukur (masuk FEAT-TEST-001).
- **Nomor baris Matrix yang baru:** belum ditetapkan; diisi saat Matrix diperbarui setelah revisi 3 DOC-003.
- **Persetujuan K4, DS-06, dan DS-07** tercatat dari pesan Pemilik; tanggal persisnya tidak dicatat; ditandatangani Pemilik 10 Des 2026.

## 6. Persetujuan

| Keputusan | Disetujui oleh | Tanggal |
|---|---|---|
| DS-01 s/d DS-08 (bagian 1) | Faisal Nisrina (Pemilik = Orang 2) | 10 Des 2026 |

K4 (termasuk klarifikasi), DS-06, dan DS-07 dijawab Pemilik dan ditandatangani 10 Des 2026. Informasi yang belum terverifikasi pada bagian 5a (E7 dan E8) tetap berstatus belum terverifikasi saat penandatanganan.

**Catatan pencatatan tanda tangan:** nama dan tanggal pada baris persetujuan dokumen ini dimasukkan oleh Claude Peninjau atas instruksi tertulis eksplisit Pemilik (percakapan Peninjau, 10 Des 2026). Ini bukan tanda tangan tulisan tangan; keabsahannya bertumpu pada instruksi Pemilik tersebut dan riwayat commit repo.

## 7. Penegasan Pemilik: regenerate QR oleh Super Admin hanya untuk siswa `active` (13 Des 2026)

Penegasan atas DS-03, **bukan perubahan** keputusan bagian 1 dan bukan koreksi baris yang sudah ditandatangani: baris bagian 2.1 untuk `POST /qr-tokens/{student_id}/regenerate` tidak diedit; bagian ini melengkapinya. Aturannya sudah diputuskan Pemilik sebelumnya (tercatat 12 Des 2026 pada catatan Board FEAT-ADMIN-001 dan pada addendum `FEAT-ADMIN-001.md`) dan sudah diimplementasikan; yang belum ada adalah penulisannya di sini dan di Matrix.

| Hal | Penegasan |
|---|---|
| Aturan | Super Admin hanya boleh me-regenerate QR siswa berstatus `active`. Siswa `inactive` atau `graduated`: **403 `forbidden`** (kode yang sudah ada; tidak ada kode galat baru). Siswa tidak ada: 404 `not_found` (tidak berubah). |
| Teacher | Tidak berubah. Teacher tetap hanya siswa di rombel aktifnya; siswa `inactive` atau `graduated` sudah tidak punya assignment aktif (ditutup saat lifecycle), sehingga Teacher secara praktis juga hanya mencapai siswa `active`. |
| Alasan | Kredensial login hanya diterbitkan untuk akun yang boleh login; siswa `inactive` dan `graduated` ditolak saat login (DB Design 5.5). Sejalan dengan DF-04 (kartu hanya untuk siswa aktif). |
| Yang tidak berubah | Regenerate tetap satu siswa per panggilan, tanpa regenerate massal, audit `qr_regenerate` beraktor pemanggil, respons `no-store`, tanpa endpoint baru, tanpa perubahan skema. |

**Dampak ke sumber kebenaran lain (disinkronkan terpisah):** Matrix #84 (teks), Business Rules 29 dan 36, Final Checklist "QR regenerate", dan Changelog v5.4; addendum Contract (bagian kartu satuan, bahan API Contract v1.4); addendum FEAT-ADMIN-001. DB Design: tidak ada perubahan.

**Persetujuan bagian 7:**

| Keputusan | Disetujui oleh | Tanggal |
|---|---|---|
| Regenerate Super Admin hanya siswa `active` (bagian 7) | Pemilik (peran dipegang pengembang backend tunggal) | 13 Des 2026 |

**Catatan pencatatan:** baris persetujuan ini ditulis oleh Claude atas instruksi tertulis eksplisit Pemilik dalam percakapan 13 Des 2026. Ini bukan tanda tangan tulisan tangan; keabsahannya bertumpu pada instruksi tersebut dan riwayat commit repo.
