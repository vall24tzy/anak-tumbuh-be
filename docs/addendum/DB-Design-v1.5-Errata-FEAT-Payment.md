# DB Design v1.5 — Errata: FEAT — pembayaran premium mandiri (tiga tabel baru)

Status: **DRAF FEAT-DOC-003, revisi 2** (Orang 2), 5 Des 2026. Revisi 2 menyesuaikan `payment_url` (boleh `NULL` sementara), `failure_reason`, dan arti `rejected_inquiry_mismatch` dengan koreksi review Orang 1 (T-1, T-3); belum diperiksa ulang Orang 1. Dokumen pasangan: `API-Contract-v1.3-Addendum-FEAT-Payment.md` (keputusan K-1 s/d K-8 **dijawab Pemilik 5 Des 2026: setuju dengan semua rekomendasi**, bagian 12 di sana; errata ini sudah memakainya). Dasar: `SoT-Amendment-FEAT-DF01-DF22.md` bagian 1 (DF-14, DF-16, DF-17, DF-19, DF-21; DF-20 ditunda, DF-22 terbuka), `DB-Design-v1.5-Errata-FEAT.md` (tabel pembayaran ditulis di sini; `students.premium_until` sudah ada), DB Design v1.5 §5.16 (`audit_logs`). Sifat: **tiga tabel baru**, **tidak ada kolom lama yang diubah atau dihapus** (pada K-1 = A). Hanya jalur **uang sungguhan** yang menunggu DF-20; tabel dan kodenya boleh dibangun dan diuji dengan `FakeGateway`.

## 1. Tabel baru

Konvensi sama dengan tabel lain: nama jamak `snake_case`, `id bigint` auto-increment, `created_at` dan `updated_at` (`timestamp`, nullable, diisi Laravel), semua `timestamp` **tanpa zona waktu, nilai UTC** (`APP_TIMEZONE=UTC`; perbandingan memakai waktu UTC dari aplikasi sebagai parameter, bukan `now()` database). Uang: **bilangan bulat rupiah**, tanpa desimal.

### 1.1 `premium_plans`

| Kolom | Tipe | Null | Bawaan | Constraint | Keterangan |
|---|---|---|---|---|---|
| `id` | `bigint` | tidak | auto | PK | |
| `code` | `varchar(30)` | tidak | | UNIQUE | `monthly`, `yearly`, dan seterusnya; tidak dapat diubah setelah dibuat |
| `name` | `varchar(100)` | tidak | | | nama tampilan |
| `duration_days` | `integer` | tidak | | CHECK `1..3650` | durasi dalam hari tetap (K-4) |
| `price_idr` | `bigint` | tidak | | CHECK `> 0` | rupiah, bilangan bulat |
| `is_active` | `boolean` | tidak | `true` | | paket nonaktif tidak tampil untuk Student dan tidak bisa dipesan |
| `created_at`, `updated_at` | `timestamp` | ya | | | |

Tidak ada `DELETE` pada tingkat aplikasi (paket dinonaktifkan). Seeder dua paket awal (bulanan, tahunan): **nilai harga diisi Pemilik**, bukan oleh dokumen ini.

### 1.2 `premium_orders`

| Kolom | Tipe | Null | Bawaan | Constraint | Keterangan |
|---|---|---|---|---|---|
| `id` | `bigint` | tidak | auto | PK | |
| `student_id` | `bigint` | tidak | | FK `students.id` ON DELETE RESTRICT | pembeli = siswa itu sendiri |
| `plan_id` | `bigint` | tidak | | FK `premium_plans.id` ON DELETE RESTRICT | |
| `plan_code` | `varchar(30)` | tidak | | | **salinan** saat pesanan dibuat |
| `plan_name` | `varchar(100)` | tidak | | | salinan |
| `duration_days` | `integer` | tidak | | | salinan; dipakai aktivasi (bukan nilai paket terkini) |
| `amount_idr` | `bigint` | tidak | | CHECK `> 0` | salinan; **satu-satunya** nominal yang berlaku untuk pesanan ini |
| `status` | `varchar(20)` | tidak | `pending` | CHECK `IN ('pending','paid','expired','failed')` | alur di Contract Payment bagian 5 |
| `gateway` | `varchar(30)` | tidak | | | kode penyedia yang dipakai (`fake` pada test) |
| `gateway_order_id` | `varchar(64)` | tidak | | UNIQUE | referensi yang **dibuat BE** dan dikirim ke penyedia; kunci pencocokan webhook |
| `gateway_reference` | `varchar(100)` | ya | `NULL` | | id transaksi milik penyedia (bila ada) |
| `payment_url` | `varchar(2048)` | ya | `NULL` | | URL halaman bayar milik penyedia; hanya dikembalikan saat `pending`. Boleh `NULL` sementara untuk pesanan `pending` yang pembuatan transaksinya belum berhasil; dipulihkan POST berikutnya (idempoten) atau berakhir `expired` |
| `expires_at` | `timestamp` | tidak | | | `created_at + TTL` (K-2) |
| `paid_at` | `timestamp` | ya | `NULL` | | |
| `activated_from` | `timestamp` | ya | `NULL` | | titik mulai perpanjangan (`max(T, premium_until siswa)`); hanya `paid` |
| `activated_until` | `timestamp` | ya | `NULL` | | nilai `students.premium_until` yang ditetapkan pesanan ini; hanya `paid` |
| `gateway_checked_at` | `timestamp` | ya | `NULL` | | terakhir kali BE memeriksa status ke penyedia (pembatas verifikasi saat baca) |
| `failure_reason` | `varchar(30)` | ya | `NULL` | | mis. `gateway_rejected` (penyedia menolak permanen pembuatan transaksi), `gateway_failed` (penyedia melaporkan gagal); tidak berisi data pribadi |
| `created_at`, `updated_at` | `timestamp` | ya | | | |

**Indeks:**
- `UNIQUE (gateway_order_id)`.
- **Unik parsial `(student_id, plan_id) WHERE status = 'pending'`**: menjamin satu pesanan `pending` per siswa per paket (permintaan ganda serentak tidak bisa membuat dua). Pesanan `pending` yang lewat `expires_at` harus ditandai `expired` **sebelum** menyisipkan pesanan baru (Contract Payment bagian 6).
- `(student_id, created_at DESC)`: riwayat siswa.
- `(status, created_at DESC)`: daftar Super Admin dengan filter status.
- `(gateway, gateway_reference)` parsial `WHERE gateway_reference IS NOT NULL`: penelusuran dari sisi penyedia.

**Yang tidak disimpan (DF-16):** nama atau kontak pembayar, nomor kartu atau rekening, payload mentah webhook. Tidak ada kolom untuk itu dan tidak boleh ditambahkan tanpa keputusan baru.

### 1.3 `payment_webhook_events`

Tabel idempotensi dan jejak penolakan. Hanya event dengan **tanda tangan terverifikasi** yang dicatat (event bertanda tangan salah tidak menyentuh database).

| Kolom | Tipe | Null | Bawaan | Constraint | Keterangan |
|---|---|---|---|---|---|
| `id` | `bigint` | tidak | auto | PK | |
| `gateway` | `varchar(30)` | tidak | | | |
| `event_id` | `varchar(100)` | tidak | | | id event unik dari penyedia; bila penyedia tidak memberi, adapter membentuknya secara deterministik dari bidang yang stabil (mis. id transaksi + status) |
| `order_id` | `bigint` | ya | `NULL` | FK `premium_orders.id` ON DELETE RESTRICT | kosong bila pesanan tidak ditemukan |
| `gateway_order_id` | `varchar(64)` | ya | `NULL` | | yang dikirim penyedia (untuk penelusuran event yang tidak cocok) |
| `gateway_status` | `varchar(20)` | tidak | | CHECK `IN ('paid','failed','expired','pending')` | status netral hasil adapter |
| `amount_idr` | `bigint` | ya | `NULL` | | nominal pada webhook |
| `outcome` | `varchar(40)` | tidak | | CHECK `IN ('processed','ignored','rejected_order_not_found','rejected_amount_mismatch','rejected_inquiry_mismatch')` | hasil pemrosesan; `rejected_inquiry_mismatch` = inquiry mengonfirmasi paid tetapi nominal berbeda (penolakan permanen); inquiry gagal atau belum paid **tidak** menulis baris |
| `occurred_at` | `timestamp` | ya | `NULL` | | waktu kejadian menurut penyedia |
| `received_at` | `timestamp` | tidak | | | waktu BE menerima (T) |
| `created_at`, `updated_at` | `timestamp` | ya | | | |

**Indeks:** `UNIQUE (gateway, event_id)` (kunci idempotensi); `(order_id)`; `(received_at)` untuk penelusuran operator.

- Event ganda **tidak** menambah baris (bentrok pada kunci unik); jawabannya `duplicate` hanya pada respons HTTP, bukan nilai `outcome`.
- Baris `processed` ditulis **dalam transaksi yang sama** dengan aktivasi premium; kegagalan aktivasi tidak meninggalkan baris. Baris penolakan dan `ignored` ditulis sendiri-sendiri. Inquiry yang gagal karena jaringan **tidak** menulis baris apa pun (Contract Payment bagian 7.1 butir 7).
- Retensi: tidak ada penghapusan otomatis (tanpa cron); pemangkasan dibahas saat go-live bila perlu.

## 2. Perubahan pada tabel yang sudah ada

**Tidak ada perubahan skema** (K-1 = A). Dua penyesuaian nilai:

- `students.premium_until`: ditulis juga oleh aktivasi pembayaran (service pembayaran, query langsung; tetap bukan `$fillable`). Kolom dan arti nilainya tidak berubah.
- `audit_logs.entity_type` (varchar 30, sudah ada dari FEAT-AUDIT-001): nilai baru **`premium_plan`** dan **`premium_order`** (keduanya ≤ 30 karakter). Nilai lama (`student`, `rombel`, `school`) tidak berubah. `AuditLog` mendapat konstanta `ENTITY_PREMIUM_PLAN` dan `ENTITY_PREMIUM_ORDER` (pola `ENTITY_STUDENT`); tidak ada perubahan skema atau `$fillable` tambahan.

Aksi audit baru (semua ≤ 50 karakter): `premium_order_paid`, `premium_plan_create`, `premium_plan_update` (Contract Payment bagian 8).

**Alternatif yang tidak dipilih (K-1 = B**, aktor kosong untuk aksi SYSTEM): migration tambahan membuat `audit_logs.actor_user_id` **nullable** mengikuti preseden F-31 (`make_audit_logs_target_user_id_nullable`), dengan test skema dan `AuditLogService::record()` menerima aktor `null` pada aksi sistem. Tidak dipakai: Pemilik memutuskan K-1 = A.

## 3. Aturan nilai yang berlaku pada tingkat database

- **Satu pesanan `pending` per (siswa, paket)**: dijamin indeks unik parsial, bukan hanya kode.
- **`gateway_order_id` unik** dan dibuat BE; dipakai mencocokkan webhook. Format dibuat deterministik-acak oleh BE (mis. awalan tetap + id pesanan + bagian acak); bukan data pribadi.
- **`status = 'paid'` tidak pernah diubah kembali** pada tingkat aplikasi (tidak ada transisi keluar dari `paid`); tidak ada constraint database untuk itu pada v1 (dijaga service dan test).
- **Salinan paket pada pesanan** (`plan_code`, `plan_name`, `duration_days`, `amount_idr`) membuat perubahan paket tidak memengaruhi pesanan yang sudah ada.
- Semua `timestamp` UTC; nilai `activated_*` memakai resolusi detik (sama dengan `premium_until`).

## 4. Migrasi dan penyebaran

- Satu migration gabungan atau satu per tabel; urutan pembuatan: `premium_plans`, `premium_orders`, `payment_webhook_events` (FK searah). `down()` menghapus dalam urutan terbalik. Dilewati bila tabel sudah ada (idempoten).
- Dijalankan lewat session pooler 5432 (`DB_DIRECT_URL`) **sebelum** deploy kode (pola F-31); setelah migration `entity_*` (FEAT-AUDIT-001) dan `premium_until` (FEAT-PREM-001). Tidak ada backfill; tabel kosong sampai paket dibuat.
- Seeder paket awal dijalankan manual oleh Pemilik pada lingkungan yang dituju (nilai harga bukan bagian kode).
- **Data pada Supabase Free dan Vercel Hobby tidak boleh berisi transaksi uang sungguhan** (D-32, D-33; DF-20 ditunda): tabel boleh ada dan diuji dengan data fiktif, tetapi pesanan sungguhan menunggu FEAT-HOST-001.
- Jalan mundur: kode lama tidak membaca tabel baru; tabel boleh dibiarkan.

## 5. Dampak ke dokumen lain

`db-gap-analysis.md`: satu catatan baru (aksi SYSTEM pada `audit_logs`, jawaban K-1). Matrix: baris #78 s/d #82 dan Business Rules #32 s/d #35 sudah ada di `Authorization_Matrix_ANAKTUMBUH_v5_4_DRAF_2.xlsx` (Contract Payment bagian 15). `DB-Design-v1.5-Errata-FEAT.md`: tidak berubah (rujukan "ditulis terpisah di FEAT-DOC-003" kini terpenuhi oleh berkas ini).
