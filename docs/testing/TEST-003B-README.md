# TEST-003B: koleksi uji API FEAT-TEST-001B (bagian H sampai L)

**Status:** koleksi BARU, **belum dijalankan oleh Pemilik** (tabel hasil di bagian 8 KOSONG). Hasil pembanding dari sandbox ada di `docs/team-log/FEAT-TEST-001B.md`; itu bukan hasil sah. Hasil sah hanya dari komputer Pemilik ke BE uji. Sumber kasus: `docs/testing/FEAT-TEST-001-draf-kasus-uji.md` bagian H, I, J, K, L (draf 12 Des 2026). Bagian A sampai E milik TEST-003A.

Berkas: `TEST-003B.postman_collection.json` (koleksi), `gen_test003b_import_files.py` (pembuat berkas import), `TEST-003B-files/` (17 berkas .xlsx kecil + `manifest.json`, dibuat dengan `--run 161226`).

## 1. Prasyarat

- BE uji = `deploy/feat-integ-001` (atau cabang yang menggabungkannya) dengan akun uji dari `docs/addendum/FEAT-INTEG-001.md` bagian 5 (`uji_superadmin`, Headmaster A `999900000000000001`, siswa `9999000002`, dan fixture lain).
- Di BE uji: `PAYMENT_GATEWAY=fake`, `PAYMENT_FAKE_ENABLED=true`, `PAYMENT_FAKE_WEBHOOK_SECRET` terisi (nilainya sama dengan variabel koleksi `fake_webhook_secret`), `PremiumPlanSeeder` sudah jalan.
- Postman (aplikasi) atau newman. **Timeout request minimal 120000 ms** (Settings, Request timeout) karena import 100 baris dan rollback bisa lama di Supabase.
- Folder berisi `.xlsx` diatur sebagai **Working directory** Postman (Settings), atau `--working-dir` pada newman.

## 2. Variabel koleksi (isi di Variables, bukan di berkas)

| Variabel | Isi |
|---|---|
| `base_url` | alamat BE uji **termasuk `/api/v1`**, mis. `https://.../api/v1` (KOSONG di berkas) |
| `password_uji` | password akun uji (KOSONG di berkas; tipe secret) |
| `fake_webhook_secret` | nilai `PAYMENT_FAKE_WEBHOOK_SECRET` BE uji (KOSONG di berkas; tipe secret) |
| `file_run` | angka `--run` yang dipakai membuat berkas import (bawaan `161226`) |
| `superadmin_username`, `hm_a_username`, `student_np_nisn` | bawaan fixture INTEG-001 (`uji_superadmin`, `999900000000000001`, `9999000002`) |

Variabel lain (token, id, `run_id`) diisi otomatis oleh skrip. `run_id` dibuat baru oleh request 0.01 pada tiap putaran.

## 3. Berkas import (.xlsx)

```
python3 gen_test003b_import_files.py --run 161226 --out TEST-003B-files     # butuh: pip install openpyxl
```

- Berkas yang LOLOS commit menjadi data permanen. Untuk **putaran kedua dan seterusnya** buat berkas dengan `--run` yang belum pernah dipakai (6 digit) dan isi `file_run` dengan angka yang sama. Putaran pertama boleh memakai berkas yang dilampirkan (`161226`).
- `g_*` untuk guru (Teacher), `s_*` untuk Super Admin, `guru_*` untuk import guru, `header_salah.xlsx` bersama. Isi tiap berkas dijelaskan di `TEST-003B-files/manifest.json` (jumlah baris dan baris yang sengaja salah).
- Skrip tidak memuat password, token, atau rahasia. Berkas tidak identik byte demi byte antar pembuatan (stempel zip), isinya sama.

## 4. Urutan dan jeda

Jalankan **seluruh koleksi berurutan**: `0 -> H -> I -> J -> K -> L`. Folder 0 harus pertama dan utuh (membuat rombel, guru, dan siswa khusus putaran ini).

- **Limiter login 5/menit per IP** (F-23). Login per folder: 0 = 2, H = 4, I = 2, L = 1. Karena itu request `H-pre` menunggu 61 detik (`setTimeout`), dan `H8-1` serta `L3` juga menunggu 61 detik agar jendela kuota bersih. Total sekitar tiga menit jeda otomatis. Bila Postman Anda tidak menunggu `setTimeout`, atur jeda manual (folder H minimal 60 detik setelah folder 0; H8 dan L3 dijalankan sendiri-sendiri).
- **Token berlaku 60 menit** (`JWT_TTL`). Bila muncul 401 massal, jalankan ulang dari folder 0.
- **Newman:** `newman run TEST-003B.postman_collection.json --working-dir <folder xlsx> --timeout-request 280000 --timeout-script 150000`. Isi `base_url`, `password_uji`, `fake_webhook_secret` pada SALINAN koleksi (nilai awal variabel). Jalankan koleksi UTUH dalam satu pemanggilan: newman membawa variabel koleksi hanya di dalam satu pemanggilan, tidak antar-pemanggilan (jangan memakai `--folder` terpisah).
- **L3** (throttle webhook, 121+ permintaan) adalah request TERAKHIR dan berulang sendiri; jangan dijalankan di Preview bersama lalu lintas webhook nyata.

## 5. Data yang tertinggal di database uji (per putaran)

Satu tahun ajaran lama, 5 rombel (`UJI-KARTU/IMPG/IMPS/LAMA/RACE {run_id}`), 2 guru dan 2 penugasan, ±4 siswa kartu, ±210 siswa hasil import, 2 pesanan pembayaran (siswa putaran itu), baris audit, token QR. Tidak ada skrip pembersih; `RefreshDatabase` tidak berlaku di BE uji. Fixture bersama (siswa `9999000001` sampai `13`, sekolah A/B) hanya DIBACA, kecuali premium siswa 1 dan rombel KARTU buatan putaran ini yang diubah lalu dikembalikan ke `null` di J3. Premium fixture tidak diubah.

## 6. Kasus yang TIDAK bisa lewat API (tidak dipalsukan)

| Kasus draf | Alasan | Cara lain |
|---|---|---|
| I7 gagal di tengah commit (rollback penuh) | Tidak ada cara memaksa exception dari API | PHPUnit `StudentImportAllOrNothingTest` dan `StudentImportRealTransactionTest`; rollback karena kesalahan DATA sudah diuji di I2/I3/I16 (nol baris tersimpan) |
| I8 dua commit serentak NISN sama | Runner Postman berurutan | skrip paralel manual; I6 menguji varian sekuensial (data berubah antara preview dan commit) |
| I15 isi `audit_logs` (`student_create`) | Tidak ada endpoint audit | query SQL di bawah |
| A13/H audit `qr_regenerate` | idem | query SQL di bawah |
| J7 jumlah query dan 10.000 siswa | tidak terukur lewat API; data uji tidak sebesar itu | yang dicatat: waktu respons `per_page=100` |
| J3 8 kombinasi premium penuh | kombinasi dengan premium SEKOLAH mengubah fixture bersama | yang dijalankan: 5 kombinasi siswa x rombel (sekolah=tidak premium); kombinasi sekolah diuji PHPUnit `StudentListSuperAdminTest` (ADMIN-004) |
| K3 query tidak per baris | tidak terukur lewat API | PHPUnit `Premium/SchoolRombelCountsTest` (ADMIN-003) |
| K5 `student_count` tahun lama "tetap" | siswa di tahun ajaran lama tidak bisa dibuat lewat API tanpa mengaktifkan ulang tahun ajaran | yang dijalankan: rombel lama ada, `qr_pending_count` 0 |
| K6 siswa tanpa baris `qr_tokens`, siswa dengan assignment aktif di dua tahun | tidak bisa dibuat lewat API | FEAT-TEST-002 (PHPUnit paritas `qr_pending_count`, tugas BE-3) |
| L1 dan L2 serentak (dua order, dua webhook bersamaan) | Runner berurutan | variannya sekuensial: L1b (order kedua mengembalikan pesanan yang sama) dan W8/W9 (event sama dua kali -> `processed` lalu `duplicate`) |
| L3 IP di log (bukan IP proxy) | log server | periksa log Vercel dan `TRUSTED_PROXIES` secara manual |
| L2 `premium_until` bertambah sekali setelah `paid` | lihat GAP-L-1 | PAY-003 (Midtrans sandbox) |

Query audit (Supabase SQL editor; sesuaikan `actor_user_id`):
`select action, actor_user_id, target_user_id, entity_type, entity_id, created_at from audit_logs where action in ('student_create','qr_regenerate') order by id desc limit 50;`
Harapan: `student_create` hanya untuk aktor Super Admin (satu baris per siswa yang dibuatnya, termasuk hasil import commit); tidak ada baris untuk Teacher; satu baris `qr_regenerate` per siswa yang kartunya terbit atau diregenerasi; tidak ada baris untuk import yang ditolak.

## 7. Temuan yang perlu keputusan Anda

**GAP-L-1 (pembayaran Fake di Preview).** `FakeGateway` menyimpan status penyedia di cache dan satu-satunya yang mengubahnya adalah `FakeGateway::setStatus()` (helper PHP yang dipakai test). Tidak ada endpoint atau webhook yang mengubahnya. Webhook `paid` memverifikasi status ke penyedia (`inquire`), jadi lewat HTTP di Preview hasilnya selalu **503 `payment_gateway_error`** (W6), dan `premium_until` tidak pernah bertambah. Akibatnya draf L2 ("dua webhook `paid` serentak -> satu `processed`, satu `duplicate`") dan alur "bayar sampai premium aktif" tidak bisa dibuktikan di Preview dengan FakeGateway. Yang bisa dan dijalankan: tanda tangan, nominal, event tidak dikenal, `pending`, `failed`, `expired`, duplikasi event (`failed` dua kali), idempotensi pesanan. Pilihan: terima batas ini dan buktikan `paid` di FEAT-PAY-003 (Midtrans sandbox); atau tugas BE terpisah (di luar TEST-001B) bila ingin jalur uji khusus. Saya tidak menambahkan jalur apa pun.

**Draf yang tidak cocok dengan kode** (koleksi mengikuti kode, draf tidak diubah): (a) draf I9 menyebut rombel tidak ada = 403 untuk Teacher; kode: validasi `exists` lebih dulu, jadi **422 `validation_failed`** (I9d); (b) draf H2 "rombel tahun lama = 200 `cards: []` untuk rombel lama"; sesuai, tetapi rombel lama di sini kosong (tidak ada siswa tahun lama); (c) draf L2 lihat GAP-L-1; (d) draf L3 menyebut IP di log; tidak bisa lewat API.

## 8. Tabel hasil (KOSONG; diisi Pemilik)

Tanggal/BE uji/commit BE: ________  Versi Postman/newman: ________  `file_run`: ________

| Folder | Request | Asersi lulus / gagal | Catatan |
|---|---|---|---|
| 0 Setup | 17 | | |
| H Kartu QR Super Admin | 28 | | |
| I Import (Teacher + Super Admin) | 74 | | |
| J Daftar siswa | 48 | | |
| K Daftar rombel | 9 | | |
| L Pembayaran | 34 | | |

**Waktu respons import (OPEN-02; target commit <= 8000 ms)**. Salin dari nama test `[I16]` di hasil run.

| Kasus | Teacher (ms) | Super Admin (ms) |
|---|---|---|
| preview 100 baris valid | | |
| commit 100 baris valid | | |
| preview 100 baris, kesalahan di baris terakhir | | |
| commit 100 baris, kesalahan di baris terakhir (rollback) | | |

Keputusan OPEN-02 (tetap 100 atau turun): ________

| Kasus tidak bisa lewat API | Dilakukan manual? Hasil |
|---|---|
| I7, I8, I15 (audit SQL), L3 IP di log | |
