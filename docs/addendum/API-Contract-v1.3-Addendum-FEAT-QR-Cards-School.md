# API Contract v1.3 — Addendum: FEAT — kartu QR sekelas dan kolom kecamatan dan kabupaten sekolah

Status: **DRAF FEAT-DOC-001** (Orang 2), 1 Des 2026; direvisi 2 Des 2026 memuat tindak lanjut review Orang 1 (T-3, T-4, dan butir 7.1 sampai 7.5). Dasar: `SoT-Amendment-FEAT-DF01-DF22.md` bagian 1 (DF-03 s/d DF-07, DF-06; diperlakukan berlaku atas instruksi Pemilik 1 Des 2026, tanda tangan tertulis menyusul), Authorization Matrix v5.4 baris #70 dan #71, API Contract v1.3 §11 (School API), §17 (Student API) dan addendum INTEG-SCHOOL-001, QR-001, INTEG-QR-001. Sifat perubahan: **additive**, kecuali satu amandemen yang sudah diputuskan: `PATCH /schools/{id}` kini menerima `kecamatan` (mengubah D-09 dan §2 addendum INTEG-SCHOOL-001; lihat bagian 2.3). Direvisi lagi 2 Des 2026: setelah review delta Orang 1 (POST menyimpan lewat `$fillable`, POST tidak diaudit, urutan field), serta menambah `kabupaten` pada sekolah dan kartu, paralel dengan `kecamatan` (penegasan Pemilik atas DF-06; `SoT-Amendment-FEAT-DF01-DF22.md` bagian 7).

## 1. `POST /api/v1/rombels/{rombel_id}/qr-cards` — kartu QR sekelas (Matrix #70)

### 1.1 Akses dan scope

- Wajib `Authorization: Bearer <token>`. Hanya **Teacher**, hanya **own active rombel** (rombel dari `teacher_class_assignments` aktif, via `TeacherScopeService`).
- Headmaster, Super Admin, Student: 403 `forbidden`. Tanpa token: 401 `unauthorized`.
- Profil Teacher berstatus `inactive` (atau tidak ditemukan): 403 `forbidden` untuk **semua** rombel, bahkan rombel sekolahnya sendiri (pola F-14; sama dengan `resolveRombel()`).
- Rombel milik sekolah lain atau tidak ada: 404 `not_found` identik (Business Rule #26). Rombel di sekolah sendiri tetapi bukan rombel aktif Teacher: 403 `forbidden`. *(Pemetaan ini mengikuti pola baris #62 dan #63; reviewer mencocokkannya dengan `HabitRecapService::resolveRombel()`.)*
- Path: `rombel_id` (integer). Tidak ada query dan tidak ada body. Parameter apa pun yang dikirim **diabaikan** (tidak dibaca, bukan ditolak; pola §24 ranking). Tidak ada mode "cetak ulang semua" (DF-04).
- Rate limit: 5 permintaan per menit **per akun** (limiter bernama `qr-cards`). Terlampaui: 429 `rate_limit_exceeded` (kode yang sudah ada, F-47). Tujuannya mencegah klik ganda atau perulangan yang membatalkan token berkali-kali.
  - **Wajib memakai middleware khusus seperti `ThrottlePasswordChange`, BUKAN `throttle:qr-cards` bawaan.** Middleware `throttle` bawaan masuk daftar prioritas Laravel sehingga berjalan **sebelum** `jwt` dan `role`; saat itu pengguna belum terautentikasi dan kunci jatuh ke satu bucket `anon` yang dipakai semua orang.
  - Kunci limiter: `id` user dari guard `api` (JWT). Urutan middleware pada route: `jwt` → `role:teacher` → throttle khusus. Permintaan 401 dan 403 karena role tidak memakai kuota; permintaan yang lolos ketiganya memakai kuota walau kemudian 403/404 pada pemeriksaan rombel.

### 1.2 Siswa yang diproses

Siswa yang memenuhi **semua** syarat:

1. `students.status = 'active'`;
2. punya `student_class_assignments` berstatus `active` di rombel itu pada Academic Year yang `is_active` di sekolahnya;
3. **belum pernah punya QR**: `qr_tokens.regenerated_at IS NULL`, termasuk siswa yang belum punya baris `qr_tokens` sama sekali (dianggap belum pernah; pola INTEG-QR-001).

Siswa `inactive` dan `graduated` tidak diproses dan tidak dihitung. Siswa yang sudah pernah punya QR tidak diubah; jumlahnya dilaporkan di `meta.skipped_already_issued`.

Catatan arti "belum pernah punya QR": baris `qr_tokens` yang dibuat saat `POST /students` berisi placeholder acak dengan `regenerated_at` NULL, dan token mentahnya tidak pernah dikirim ke siapa pun. Jadi "belum pernah punya QR" berarti **belum pernah dicetak**. Konsekuensinya, siswa lama yang QR-nya pernah diregenerasi (misalnya saat uji coba) **terlewat** oleh kartu sekelas dan tercatat di `skipped_already_issued`; kartunya dibuat lewat regenerate satuan (bagian 1.6).

### 1.3 Efek

- Untuk tiap siswa yang memenuhi syarat dibuat token QR baru dengan logika yang sama dengan `QrTokenService::regenerate()` (satu sumber penandatanganan payload; tidak boleh disalin). Token lama (bila ada) tidak berlaku lagi dan `qr_regenerated_at` terisi.
- **Implementasi:** `regenerate()` saat ini juga memuat pemeriksaan scope Teacher dan menulis audit langsung. Ekstrak **inti penerbitan token** (buat token, `updateOrCreate(['student_id'])`, `signPayload`) menjadi method tersendiri yang dipakai bersama oleh `regenerate()` dan kartu sekelas. Kontrak `regenerate()` tidak berubah. `updateOrCreate` membuat baris `qr_tokens` bila belum ada, sehingga siswa tanpa baris tetap terproses.
- **Seluruh proses dalam satu transaksi database (DF-05).** Kegagalan di tengah menggulung semua perubahan: tidak ada token siapa pun yang berubah, respons 500 `internal_error` (envelope standar).
- Audit: satu baris per siswa, `action = qr_regenerate` (aksi yang sama dengan regenerate satuan; tidak ada nama action baru), `actor_user_id` = Teacher, `target_user_id` = `users.id` siswa. Ditulis **setelah transaksi commit**. Alasan teknis: audit yang gagal **di dalam** transaksi PostgreSQL membuat transaksi berstatus aborted, sehingga atomisitas tidak boleh bergantung pada try/catch audit (non-blocking; `AuditLogService` tidak pernah melempar exception, D-16). Request yang gagal tidak menghasilkan baris audit.
- Sesi JWT siswa yang sedang login tidak terpengaruh (token QR dan JWT terpisah).

### 1.4 Respons 200

```json
{
  "data": {
    "rombel": { "id": 12, "name": "VII-A" },
    "school": { "id": 3, "name": "SDN 1 Contoh", "kecamatan": "Cileunyi", "kabupaten": "Kabupaten Bandung" },
    "cards": [
      { "student_id": 55, "fullname": "Budi Santoso", "qr_payload": "<string>" }
    ]
  },
  "meta": { "total": 1, "skipped_already_issued": 31 }
}
```

- `rombel`, `school`: satu kali di tingkat atas (bukan per kartu). `school.kecamatan` dan `school.kabupaten` masing-masing bernilai `null` bila belum diisi.
- `cards`: urut `fullname ASC`, lalu `id ASC`. Tidak dipaginasi (proses harus atomik; ukuran rombel diasumsikan puluhan siswa).
- `qr_payload`: string yang formatnya identik dengan respons `POST /qr-tokens/{student_id}/regenerate` dan diterima `POST /auth/login/student/qr` apa adanya.
- Tidak ada siswa yang memenuhi syarat: 200 dengan `cards: []`, `meta.total: 0`.
- Header respons: `Cache-Control: no-store`, dipasang oleh endpoint ini sendiri (tidak ada middleware global; saat ini hanya endpoint foto siswa yang mengirim `private, no-store`). Respons 401, 403, 404, dan 429 tidak wajib memuat header ini. `qr_payload` adalah kredensial login: **tidak boleh** masuk log aplikasi, log akses, atau alat pemantauan, dan tidak ditulis ke berkas oleh backend (DF-03: tidak ada PDF di server).

### 1.5 Keterbatasan yang diterima (konsekuensi DF-04)

- **Tidak idempoten.** Panggilan kedua pada rombel yang sama tidak mengembalikan token yang sudah dibuat (token mentah tidak tersimpan; hanya hash). Bila respons pertama tidak sampai ke klien (timeout, jaringan putus) padahal transaksi sudah commit, siswa-siswa itu kini berstatus "sudah pernah" dan tidak akan muncul lagi. Pemulihannya per siswa lewat `POST /qr-tokens/{student_id}/regenerate` (tidak berubah).
- Konsekuensi untuk FE: **tanpa retry otomatis**, tombol tidak bisa ditekan dua kali, dan payload hanya di memori halaman (lihat FE-QR-002).

### 1.6 Kartu satuan (QR hilang atau siswa baru)

Tidak ada endpoint baru. Memakai `POST /api/v1/qr-tokens/{student_id}/regenerate` (Teacher, own active rombel) yang sudah ada dan tidak berubah. FE menggambar satu kartu dari respons endpoint itu.

## 2. Kolom `kecamatan` dan `kabupaten` pada sekolah (Matrix #71)

### 2.1 Field

`kecamatan` dan `kabupaten`: masing-masing string atau `null`, maksimal 100 karakter (`schools.kecamatan varchar(100) NULL`, `schools.kabupaten varchar(100) NULL`). Spasi di tepi dipangkas (`TrimStrings`); string kosong dinormalisasi menjadi `null`. Sekolah lama bernilai `null` pada keduanya. Keduanya **berdiri sendiri**: tidak ada validasi silang antar wilayah dan tidak ada tabel master wilayah. Nilai `kabupaten` adalah teks bebas. Karena sekolah di wilayah kota tidak berada di "kabupaten", nilai ditulis lengkap dengan jenisnya (mis. `Kabupaten Bandung` atau `Kota Bandung`) dan label di FE sebaiknya "Kabupaten/Kota".

### 2.2 `POST /api/v1/schools` (Super Admin)

Body menjadi `{ "name": "string", "address": "string (optional)", "kecamatan": "string (optional)", "kabupaten": "string (optional)" }`. `kecamatan` dan `kabupaten` opsional: tanpa keduanya sekolah tetap terbentuk (nilai `null`). Upload logo tetap lewat mekanisme terpisah. Validasi masing-masing: `nullable|string|max:100`, galat → 422 `validation_failed`.

`POST /schools` menyimpan kedua field: `kecamatan` dan `kabupaten` **masuk `School::$fillable`** (`SchoolService::store()` memakai `School::create($data)`; tanpa itu nilainya tidak tersimpan diam-diam, errata DB bagian 1). **`POST /schools` tidak menulis audit**: aksi create sekolah tidak diaudit, seperti sekarang; audit `school_kecamatan_update` dan `school_kabupaten_update` hanya pada `PATCH /schools/{id}`.

### 2.3 `PATCH /api/v1/schools/{id}` (Super Admin) — menggantikan §2 "Aturan field" addendum INTEG-SCHOOL-001

- Field yang diizinkan: **`name`**, **`kecamatan`**, dan **`kabupaten`**. Request wajib memuat **sekurang-kurangnya salah satunya**; ketiganya hilang → 422 `validation_failed`. Field yang tidak dikirim tidak berubah.
  - **Implementasi validasi:** aturan `name` berubah dari `required` menjadi `sometimes|required`, dan pengecekan "minimal salah satu" memakai `array_key_exists` pada input. **Jangan memakai `required_without` (mis. `required_without:kecamatan,kabupaten`)**: validator Laravel menganggap `kecamatan: null` atau `kabupaten: null` sebagai "tidak ada", sehingga request `{ "kecamatan": null }` atau `{ "kabupaten": null }` (hapus nilai) akan ditolak.
  - Middleware aplikasi mengubah `""` menjadi `null` sebelum validasi, jadi `""` dan `null` berperilaku sama (menghapus nilai).
  - `SchoolService::update()` saat ini hanya membaca `$data['name']` dengan satu `isDirty`; perluas untuk tiga field (`name`, `kecamatan`, `kabupaten`) dan tiga audit terpisah.
- `name`: aturan tidak berubah (string, maks 150, unik di aplikasi dengan mengabaikan id sekolah yang diubah). Request lama yang hanya mengirim `name` tetap berlaku.
- `kecamatan` dan `kabupaten`: masing-masing `nullable|string|max:100`. Mengirim `null` atau string kosong menghapus nilai.
- Allowlist `UpdateSchoolRequest::$allowed` menjadi `['name', 'kecamatan', 'kabupaten']`. Field lain (`address`, `logo`, `logo_path`, `id`, `school_id`, `teachers_count`, `premium_until`, dan sebagainya) tetap ditolak 422 `protected_field` dengan `error.details[].field` berisi nama field, walau field yang valid ikut dikirim. Seluruh request ditolak, tanpa silent-drop. (`premium_until` hanya lewat `PATCH /schools/{id}/premium`, lihat addendum FEAT-Premium.)
- "Diisi sekali" (DF-06) adalah praktik pengisian, bukan larangan: Super Admin boleh memperbaiki nilai yang salah.
- Respons 200: `SchoolResource` (tanpa counts), kini memuat `kecamatan` dan `kabupaten`.
- Audit (D-14, D-15): `name` berubah → `school_name_update` (tidak berubah). `kecamatan` berubah → `school_kecamatan_update`; `kabupaten` berubah → `school_kabupaten_update` (dua action baru, pola yang sama). Beberapa field berubah sekaligus → satu baris per field yang berubah. Nilai sama (setelah normalisasi) → 200 tanpa baris audit. `actor_user_id` = Super Admin, `target_user_id = null`; untuk `school_kecamatan_update` dan `school_kabupaten_update` juga `entity_type = 'school'` dan `entity_id` = id sekolah (K-3; kolom baru, errata DB Design bagian 4). `school_name_update` **tidak diubah** (tanpa `entity_*`).
- Role selain Super Admin: 403; tanpa token: 401; id tidak ada: 404.

### 2.4 `GET /api/v1/schools` dan `GET /api/v1/schools/{id}`

`SchoolResource` menambah `kecamatan` lalu `kabupaten` di AKHIR objek `data` (setelah `teachers_count`/`students_count` bila ada). Tidak ada perubahan lain. Endpoint ini hanya untuk Super Admin, sehingga tidak ada role lain yang melihat field baru lewat resource ini. **Urutan field baru pada `SchoolResource` ditetapkan: `kecamatan`, `kabupaten`, lalu `premium_until`** (yang terakhir ditambahkan FEAT-PREM-001, addendum Premium bagian 2).

### 2.5 Yang tidak berubah

`GET /auth/me` Student tetap memuat `school: {id, name}` tanpa `kecamatan` dan `kabupaten`. Data wilayah untuk kartu datang dari respons bagian 1.4.

## 3. Test yang diwajibkan (acuan reviewer)

**FEAT-QR-001** (`tests/Feature/Student/QrCardsTest.php`):
- role: Teacher own active rombel 200; Headmaster, Super Admin, Student 403; tanpa token 401; rombel sekolah lain atau tidak ada 404; rombel sekolah sendiri bukan rombel aktif Teacher 403;
- hanya siswa `active` dengan `qr_regenerated_at` null; `inactive`, `graduated`, dan yang sudah punya QR tidak berubah (token dan hash sama sebelum dan sesudah); siswa tanpa baris `qr_tokens` ikut diproses;
- atomik: kegagalan terpaksa pada siswa ke-N membuat nol token berubah dan nol `qr_regenerated_at` terisi;
- `qr_payload` lolos `POST /auth/login/student/qr` (end-to-end); panggilan kedua pada rombel yang sama mengembalikan `cards: []` dan `skipped_already_issued` sesuai;
- header `Cache-Control: no-store`; `qr_payload` tidak ada di log (uji dengan log channel palsu); satu baris audit `qr_regenerate` per siswa dan tidak ada untuk request gagal;
- throttle: permintaan ke-6 dalam semenit dari akun yang sama 429, akun lain tidak terpengaruh;
- parameter tak dikenal (mis. `mode=all`) diabaikan dan tidak mengubah perilaku;
- profil Teacher `inactive` mendapat 403 pada rombel mana pun (termasuk rombel sekolahnya sendiri);
- limiter: lima permintaan per menit per akun; permintaan tanpa token (401) tidak memakai kuota dan dua akun berbeda tidak berbagi bucket (membuktikan kunci bukan `anon`); middleware berjalan sesudah `jwt` dan `role`;
- siswa yang QR-nya sudah pernah diregenerasi dilewati (masuk `skipped_already_issued`) dan token mereka tidak berubah;
- routing: `POST /rombels/{rombel_id}/qr-cards` tidak bertabrakan dengan route `rombels` lain (test routing sederhana);
- audit ditulis setelah commit: kegagalan terpaksa tidak meninggalkan baris audit.

**FEAT-SCHOOL-001**:
- `POST /schools` dengan dan tanpa `kecamatan` dan `kabupaten`; masing-masing lebih dari 100 karakter 422;
- `POST /schools` menyimpan `kecamatan` dan `kabupaten` (nilai benar-benar tersimpan, bukan diabaikan karena `$fillable`) dan **tidak menulis baris audit** (tidak ada baris `audit_logs` setelah create sekolah);
- `PATCH /schools/{id}` hanya `name`, hanya `kecamatan`, hanya `kabupaten`, kombinasinya, `{ "kecamatan": null }`, `{ "kabupaten": null }`, dan `""` (menghapus nilai dan berhasil 200), tanpa ketiganya 422, `address`/`premium_until` ikut dikirim 422 `protected_field`;
- audit: `school_name_update`, `school_kecamatan_update`, dan `school_kabupaten_update` hanya saat berubah, satu baris per field yang berubah; dua yang terakhir mengisi `entity_type = 'school'` dan `entity_id` yang benar, `school_name_update` tetap tanpa `entity_*`;
- sekolah lama (`kecamatan` dan `kabupaten` null) tetap berfungsi di semua endpoint.

## 4. Untuk penggabungan ke API Contract v1.4

§11: perbarui "Request Body — POST /schools" dan ganti pernyataan "tidak ada PATCH" (sudah digantikan INTEG-SCHOOL-001) dengan bagian 2.3 ini. §17: tambahkan referensi kartu sekelas dan kartu satuan. §9 katalog `error.code`: `rate_limit_exceeded` kini juga dipakai `qr-cards` (bukan hanya login). Daftar endpoint: tambah `POST /rombels/{rombel_id}/qr-cards`.

## Revisi 15 Des 2026 (FEAT-QR-002)

`data.rombel` pada respons `POST /api/v1/rombels/{rombel_id}/qr-cards` menjadi `{ "id", "name", "grade_level" }`, dengan `grade_level` bilangan bulat (integer). Bagian 1.4 di atas dibiarkan sebagai riwayat; blok revisi inilah yang berlaku. Rincian ada di `docs/addendum/FEAT-QR-001.md` (bagian yang diperbarui) dan `docs/team-log/FEAT-QR-002.md` pada cabang `deploy/feat-qr-002` (commit `e4f682c`).
