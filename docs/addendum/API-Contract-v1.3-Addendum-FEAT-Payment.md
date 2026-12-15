# API Contract v1.3 — Addendum: FEAT — pembayaran premium mandiri (paket, pesanan, webhook)

Status: **DRAF FEAT-DOC-003, revisi 3** (Orang 2), 5 Des 2026, dasar revisi 2 (commit `ef4fadf`). Revisi 3 memuat: **T-2b** (pembeda `fake` memakai `PAYMENT_FAKE_ENABLED`, bukan `APP_ENV`; bagian 10, 11, 13), penyempitan kode galat (bagian 9), aturan klasifikasi kegagalan adapter (bagian 11), **N-1**, **C-1**, **C-2** (pesanan sudah `paid` menerima webhook lagi: `ignored`), **C-9**, dan penamaan keputusan **KP-1 s/d KP-8**. Catatan **C-3 s/d C-8** menjadi AC tambahan FEAT-PAY-001 dan FEAT-PAY-002 (laporan FEAT-DOC-003). Revisi 3 diperiksa ulang oleh pembanding Claude (12 Des 2026; lihat `docs/team-log/FEAT-DOC-003.md`, bagian "Pemeriksaan ulang revisi 3"). **Koreksi 12 Des 2026:** bagian 10 butir (2) dan bagian 13 test (2) diselaraskan ke SoT-Amendment bagian 9 (rahasia kosong = 503 `fake_disabled`, bukan 401).

**Dokumen ini tidak bergantung pada penyedia pembayaran (DF-22).** Semua yang spesifik penyedia (format body webhook, nama header tanda tangan, algoritma tanda tangan, URL API, nama field) berada di balik interface `PaymentGateway` dan ditulis di FEAT-PAY-004. Pengujian FEAT-PAY-001 dan FEAT-PAY-002 memakai `FakeGateway`. **Uang sungguhan tidak boleh diterima** sebelum DF-20 diputuskan dan FEAT-HOST-001 selesai (D-32, D-33).

## 1. Prinsip (diturunkan dari keputusan Pemilik)

- **Hosted checkout** (DF-16): pembayaran terjadi di halaman milik penyedia (QRIS, virtual account, e-wallet). Sistem kita **tidak menyimpan** data kartu, nama atau kontak pembayar, dan tidak menyimpan payload mentah webhook.
- **Dua paket** (DF-17): bulanan dan tahunan, di tabel `premium_plans`; Super Admin mengubah harga dan paket **tanpa deploy**. Pembelian mandiri **hanya untuk siswa, untuk dirinya sendiri**; premium kelas dan sekolah tetap diatur Super Admin (Premium addendum bagian 3).
- **Aktif otomatis, berhenti otomatis, tanpa tagihan berulang** (DF-19): tidak ada penjadwal dan tidak ada antrean; kedaluwarsa dihitung saat dibaca. Bayar lagi sebelum habis menambah masa **dari akhir masa lama**.
- **Refund manual** (DF-21): ditangani Super Admin di penyedia; Super Admin mengurangi `premium_until` lewat `PATCH /students/{id}/premium` (Matrix #72). Riwayat pesanan terlihat oleh siswa (sendiri) dan Super Admin.
- **Nominal selalu dari database.** Klien tidak pernah mengirim nominal atau durasi.
- **Kebenaran status ada di penyedia.** Webhook hanya pemicu; sebelum mengaktifkan, BE memeriksa status langsung ke penyedia (inquiry) dan mencocokkan nominal.

## 2. Waktu, uang, dan status

- Semua waktu: ISO 8601 UTC dengan akhiran `Z` (sama dengan `qr_regenerated_at` dan `premium_until`); kolom bertipe `timestamp` tanpa zona waktu, nilai UTC, resolusi detik. Waktu acuan "sekarang" (**T**) = `PremiumResolver::now()` (UTC, detik penuh). **Pecahan detik tidak pernah disimpan** (addendum Premium bagian 3, keputusan teknis 2 FEAT-PREM-001): T, `premium_until`, `activated_from`, dan `activated_until` selalu detik penuh. FE menampilkan dalam Asia/Jakarta (FE-PAY-003); BE tidak.
- Uang: bilangan bulat **rupiah** (`price_idr`, `amount_idr`), tanpa desimal; mata uang tetap IDR.
- Status pesanan (`premium_orders.status`): `pending`, `paid`, `expired`, `failed`.

## 3. Paket premium (Matrix #78, #79)

Dikelola Super Admin; dua paket awal (`monthly`, `yearly`) dibuat lewat seeder atau `POST` oleh Super Admin (nilai awalnya diisi Pemilik, bukan di dokumen ini). Tidak ada `DELETE`: paket dinonaktifkan (`is_active = false`) supaya pesanan lama tetap merujuk paket yang sama.

### 3.1 `GET /api/v1/premium/plans`
- Role: **Student** dan **Super Admin**; Headmaster dan Teacher 403 `forbidden`; tanpa token 401. **Student non-premium boleh** (endpoint ini TIDAK memakai middleware `premium`; justru dipakai untuk membeli).
- Student: hanya paket **aktif**. Super Admin: **semua** paket termasuk yang nonaktif.
- Tanpa paginasi (jumlah paket kecil; sengaja menyimpang dari §7). Urutan: `duration_days ASC`, `id ASC`.
- Item: `{ "id": 1, "code": "monthly", "name": "Premium Bulanan", "duration_days": 30, "price_idr": 25000, "is_active": true }`.

### 3.2 `POST /api/v1/premium/plans` (Super Admin)
Body: `{ "code", "name", "duration_days", "price_idr", "is_active" }`.
- `code`: wajib, `^[a-z0-9_-]{2,30}$`, unik; **tidak dapat diubah** setelah dibuat. `name`: wajib, maks 100. `duration_days`: wajib, bilangan bulat 1 s/d 3650. `price_idr`: wajib, bilangan bulat ≥ 1 (batas minimum penyedia diperiksa saat membuat transaksi, bukan di sini). `is_active`: opsional, bawaan `true`.
- Respons 201: `{ "data": { ...item 3.1 } }`. Kode ganda atau field salah: 422 `validation_failed`. Role lain 403.
- Audit: `premium_plan_create` (bagian 8).

### 3.3 `PATCH /api/v1/premium/plans/{id}` (Super Admin)
Allowlist `name`, `duration_days`, `price_idr`, `is_active`. Field lain (termasuk `code`, `id`) ditolak **422 `protected_field`** dengan `error.details[].field` berisi nama field; seluruh request ditolak (pola F-45). Body tanpa satu pun field allowlist: 422. Id tidak ada: 404. Respons 200 memuat item 3.1.
- **Perubahan harga atau durasi hanya berlaku untuk pesanan BARU.** Pesanan yang sudah dibuat menyimpan salinan (`plan_code`, `plan_name`, `duration_days`, `amount_idr`).
- Audit: `premium_plan_update` hanya bila ada nilai yang benar-benar berubah (D-14).

## 4. Pesanan (Matrix #80, #81)

Representasi pesanan (`order`):

| Field | Tipe | Student | Super Admin | Keterangan |
|---|---|---|---|---|
| `id` | int | ya | ya | |
| `plan` | `{ "id", "code", "name" }` | ya | ya | dari salinan pada pesanan |
| `duration_days` | int | ya | ya | salinan |
| `amount_idr` | int | ya | ya | salinan, dibaca dari paket saat pesanan dibuat |
| `status` | string | ya | ya | `pending`, `paid`, `expired`, `failed`; `pending` yang sudah lewat `expires_at` ditampilkan `expired` (bagian 6) |
| `payment_url` | string atau `null` | ya | ya | URL halaman bayar penyedia; terisi **hanya** bila `status = pending` |
| `created_at`, `expires_at` | ISO | ya | ya | |
| `paid_at` | ISO atau `null` | ya | ya | |
| `activated_until` | ISO atau `null` | ya | ya | nilai `students.premium_until` yang ditetapkan pesanan ini (hanya `paid`) |
| `activated_from` | ISO atau `null` | tidak | ya | titik mulai perpanjangan (hanya `paid`); membantu refund manual |
| `student` | `{ "id", "name", "nisn", "school": { "id", "name" } }` | tidak | ya | |
| `gateway`, `gateway_order_id`, `gateway_reference` | string | tidak | ya | rujukan teknis untuk penelusuran di penyedia |

Siswa tidak melihat rujukan penyedia dan tidak melihat data sensitif apa pun (FE-PAY-003 butir 3).

### 4.1 `POST /api/v1/premium/orders` (Student, untuk dirinya sendiri)
- Role: **hanya Student**; Super Admin, Headmaster, Teacher 403 `forbidden`; tanpa token 401. Tanpa middleware `premium`. Throttle: **10 per menit per akun** lewat middleware khusus setelah `jwt` dan `role` (pola `ThrottlePasswordChange`), 429 `rate_limit_exceeded`.
- Body: `{ "plan_id": 1 }`. **Hanya `plan_id`.** Field `amount`, `price`, `price_idr`, `duration_days`, `student_id`, atau field lain ikut dikirim: 422 `field_not_accepted` (tidak diabaikan diam-diam; nominal tidak pernah dari klien).
- `plan_id` tidak ada: 422 `validation_failed` (rule `exists`; pola N-1). Paket ada tetapi nonaktif: 422 `plan_not_available`.
- Alur: (1) tandai `expired` pesanan `pending` milik siswa yang sudah lewat `expires_at`; (2) bila siswa sudah punya pesanan **`pending` untuk paket yang sama** dan belum lewat `expires_at`, ambil pesanan itu (KP-5): bila `payment_url` sudah terisi kembalikan apa adanya (**200**, bukan 201); bila `payment_url` **masih kosong** (permintaan sebelumnya putus di tengah), ulangi langkah (4) dan (5) untuk pesanan itu lalu kembalikan (200); (3) bila tidak ada, buat baris `pending` (nominal dan durasi disalin dari paket, `gateway_order_id` dibuat BE, `expires_at = T + TTL`, TTL dari konfigurasi, bawaan 24 jam; KP-2) dan **commit**; (4) panggil `PaymentGateway::createTransaction` **di luar transaksi database**; (5) simpan `payment_url` dan `gateway_reference`.
- **`createTransaction` wajib idempoten per `gatewayOrderId`** (kewajiban adapter, diuji pada test kontrak yang sama untuk `FakeGateway` dan adapter nyata): pemanggilan ulang dengan `gatewayOrderId` yang sama mengembalikan transaksi dan URL yang sama (adapter yang penyedianya menjawab "id ganda" mengambil transaksi yang ada lewat `inquire` atau pencarian), tidak membuat transaksi kedua.
- **Kegagalan pada langkah (4):** adapter membedakan **penolakan permanen** penyedia (mis. nominal di bawah minimum; `GatewayRejectedException`) dari **kegagalan sementara atau tidak pasti** (jaringan, batas waktu, 5xx, dan 401, 403, 429 dari penyedia; klasifikasi lengkap di bagian 11). Penolakan permanen: pesanan ditandai `failed` (`failure_reason = gateway_rejected`) dan respons **422 `payment_gateway_error`**. Kegagalan sementara: pesanan **tetap `pending` tanpa `payment_url`** (transaksi mungkin sudah ada di penyedia; menandai `failed` bisa membuat transaksi yatim yang nanti dibayar), respons **502 `payment_gateway_error`**, dan POST berikutnya mengulang langkah (4) (idempoten) dan mengisi URL. **Invariant:** pesanan `pending` tanpa `payment_url` hanya bersifat sementara; ia dipulihkan oleh POST berikutnya, atau berakhir `expired` saat `expires_at` bila tidak pernah pulih; POST tidak pernah mengembalikan pesanan dengan URL kosong sebagai hasil sukses.
- Dua permintaan serentak: indeks unik parsial `(student_id, plan_id) WHERE status = 'pending'` menjamin satu pesanan; permintaan yang kalah membaca dan mengembalikan pesanan pemenang (200). Diuji dengan permintaan ganda.
- Respons 201 (baru) atau 200 (dipakai ulang): `{ "data": { ...order, bentuk Student } }`.
- Siswa yang sudah premium lewat kelas atau sekolah **boleh** membeli (KP-6); pembelian hanya memperpanjang tingkat siswa. Siswa yang tidak aktif (lifecycle) tidak sampai ke sini (middleware sesi, F-14).

### 4.2 `GET /api/v1/premium/orders`
- Role: **Student** (hanya pesanan sendiri) dan **Super Admin** (semua, global); Headmaster dan Teacher 403. Tanpa middleware `premium`.
- Query: `page`, `per_page` (§7; bawaan 20, maks 100); `status` (satu dari empat nilai). **Hanya Super Admin:** `student_id`, `school_id`, `plan_id`, `created_from`, `created_to` (tanggal `YYYY-MM-DD`, UTC, batas bawah inklusif dan batas atas eksklusif hari berikutnya). Filter yang tidak berlaku untuk role pemanggil: 422 `validation_failed`.
- Urutan: `created_at DESC`, `id DESC`. `meta`: `{ page, per_page, total, total_pages }`.
- Sebelum query, pesanan `pending` yang lewat `expires_at` (dalam lingkup pemanggil) ditandai `expired` (bagian 6), sehingga filter `status` konsisten.

### 4.3 `GET /api/v1/premium/orders/{id}`
- Student: hanya miliknya; milik siswa lain **404** (§26). Super Admin: semua. Id tidak ada: 404.
- **Verifikasi ke penyedia saat webhook tertunda:** bila pesanan `pending`, belum lewat `expires_at`, dibuat lebih dari **60 detik** lalu, dan `gateway_checked_at` kosong atau lebih dari **30 detik** lalu, BE memanggil `PaymentGateway::inquire`. Bila penyedia menyatakan **paid**, BE menjalankan aktivasi yang sama dengan webhook (bagian 7, idempoten); `failed` atau `expired` diperbarui sesuai aturan bagian 5. Penyedia tidak dapat dihubungi: BE mengembalikan status yang tersimpan, **tanpa galat** (batas waktu panggilan pendek, bawaan 3 detik). Dipakai FE-PAY-002 (polling terbatas; status hanya dari BE, bukan dari parameter redirect).
- Respons 200: `{ "data": { ...order } }`.

### 4.4 Daftar pembayaran bermasalah untuk Super Admin (FE-PAY-004)
Tidak ada endpoint tambahan. Super Admin memakai `GET /premium/orders` dengan filter `status` (mis. `pending` lama atau `failed`) dan `created_from`/`created_to`. Pesanan dengan webhook yang ditolak tercatat di `payment_webhook_events` (errata DB); **tidak ada endpoint baca untuk tabel itu pada v1** (dibaca lewat database oleh operator).

### 4.5 Contoh

Contoh bersifat ilustratif (nilai dan teks `message` mengikuti implementasi; bentuk envelope mengikuti §9).

`POST /api/v1/premium/orders` (Student) — request dan respons 201:

```json
{ "plan_id": 1 }
```
```json
{ "data": {
  "id": 41,
  "plan": { "id": 1, "code": "monthly", "name": "Premium Bulanan" },
  "duration_days": 30,
  "amount_idr": 25000,
  "status": "pending",
  "payment_url": "https://pay.example-provider.test/checkout/abc123",
  "created_at": "2026-12-10T03:00:00Z",
  "expires_at": "2026-12-11T03:00:00Z",
  "paid_at": null,
  "activated_until": null
} }
```

`GET /api/v1/premium/orders` (Super Admin), satu item `paid`:

```json
{ "data": [ {
  "id": 41,
  "plan": { "id": 1, "code": "monthly", "name": "Premium Bulanan" },
  "duration_days": 30,
  "amount_idr": 25000,
  "status": "paid",
  "payment_url": null,
  "created_at": "2026-12-10T03:00:00Z",
  "expires_at": "2026-12-11T03:00:00Z",
  "paid_at": "2026-12-10T03:04:12Z",
  "activated_from": "2026-12-10T03:04:12Z",
  "activated_until": "2027-01-09T03:04:12Z",
  "student": { "id": 55, "name": "Siswa 3001", "nisn": "3001", "school": { "id": 3, "name": "SD Contoh" } },
  "gateway": "fake",
  "gateway_order_id": "ATP-41-k3j9x2",
  "gateway_reference": null
} ],
  "meta": { "page": 1, "per_page": 20, "total": 1, "total_pages": 1 } }
```

`POST /api/v1/premium/orders` dengan nominal dari klien — 422:

```json
{ "error": { "code": "field_not_accepted", "message": "Field tidak diterima.",
  "details": [ { "field": "amount", "reason": "field_not_accepted", "message": "amount tidak diterima; nominal dibaca dari paket." } ] } }
```

`POST /api/v1/webhooks/payment` — 200, 401, 422:

```json
{ "data": { "outcome": "processed" } }
```
```json
{ "error": { "code": "invalid_signature", "message": "Tanda tangan tidak valid.", "details": [] } }
```
```json
{ "error": { "code": "amount_mismatch", "message": "Nominal tidak cocok dengan pesanan.", "details": [] } }
```

## 5. Status pesanan

```
            gateway: paid (terverifikasi)
  pending ───────────────────────────────▶ paid        (terminal; tidak pernah turun)
     │  \                                     ▲
     │   \ gateway: failed/cancelled          │ gateway: paid (terverifikasi), KP-3
     │    ▼                                   │
     │   failed ──────────────────────────────┤
     │ T ≥ expires_at (dibaca)                │
     ▼                                        │
  expired ────────────────────────────────────┘
```

| Dari → ke | Syarat |
|---|---|
| `pending → paid` | status **paid** dikonfirmasi penyedia (inquiry) dan `amount_idr` sama; aktivasi bagian 7 |
| `pending → expired` | T ≥ `expires_at`, dihitung saat dibaca (tanpa penjadwal), atau penyedia melaporkan kedaluwarsa |
| `pending → failed` | penyedia melaporkan gagal, dibatalkan, atau ditolak; atau penyedia **menolak permanen** pembuatan transaksi (`gateway_rejected`); kegagalan sementara saat membuat transaksi **tidak** mengubah status |
| `expired → paid`, `failed → paid` | **uang yang benar-benar masuk selalu diaktifkan** bila penyedia mengonfirmasi paid dan nominal cocok (KP-3) |
| `paid → apa pun` | **tidak ada.** Webhook `failed`, `expired`, atau `pending` untuk pesanan `paid` diabaikan (tidak merusak status) |
| `failed → expired`, `expired → failed` | tidak ada |

Webhook tidak berurutan (mis. `expired` tiba setelah `paid`; `pending` tiba setelah `paid`) tidak mengubah apa pun dan dicatat `ignored`.

## 6. Kedaluwarsa tanpa penjadwal

Tidak ada cron dan tidak ada antrean. "Kedaluwarsa dihitung saat dibaca": status efektif sebuah pesanan `pending` dengan `expires_at <= T` adalah `expired`. Agar filter dan indeks unik parsial konsisten, **setiap operasi baca atau buat** (bagian 4) lebih dulu menjalankan `UPDATE premium_orders SET status = 'expired' WHERE status = 'pending' AND expires_at <= :T` pada lingkup pemanggil (satu siswa untuk Student, seluruh tabel untuk Super Admin). Pembaruan ini idempoten dan hanya menyalin status yang sudah berlaku menurut waktu.

## 7. Webhook dan aktivasi premium (Matrix #82)

### 7.1 `POST /api/v1/webhooks/payment`
- **Publik, tanpa JWT** (di luar grup `jwt`). Penyedia, bukan pengguna, yang memanggil. Keamanan hanya dari **verifikasi tanda tangan**.
- Throttle khusus per IP: **120 per menit** (dapat diubah; penyedia memakai banyak IP). Batas ukuran body kecil (mis. 64 KB). Tidak memakai CORS.
- Format body dan header tanda tangan **ditentukan adapter penyedia** (FEAT-PAY-004). Kewajiban umum: verifikasi memakai **body mentah** (bukan hasil parse ulang) dan `hash_equals` (waktu-konstan) di dalam adapter, dan **dilakukan sebelum tulis apa pun ke database**.

Urutan pemrosesan (FEAT-PAY-002). **Aturan inti: baris event ditulis dalam transaksi yang SAMA dengan efek yang dicatatnya**, sehingga kegagalan di tengah jalan tidak meninggalkan event yang membuat percobaan ulang penyedia dianggap duplikat:

1. **Tanda tangan salah atau hilang → 401 `invalid_signature`**, tanpa efek apa pun (tidak ada baris di `payment_webhook_events`, tidak ada perubahan pesanan; hanya log tanpa payload).
2. `PaymentGateway::verifyWebhook(rawBody, headers)` menghasilkan objek netral: `eventId`, `gatewayOrderId`, `status` (`paid`, `failed`, `expired`, `pending`), `amountIdr` (**boleh kosong untuk status selain `paid`**, karena notifikasi `failed` dan `expired` sering tanpa nominal), `occurredAt`, `gatewayReference`.
3. **Cek duplikat (baca):** `(gateway, event_id)` sudah ada di `payment_webhook_events` → **200** `outcome = "duplicate"`, tanpa efek.
4. Pesanan dicari lewat `gatewayOrderId` (**tanpa mensyaratkan `payment_url`**: pesanan `pending` yang `payment_url`-nya masih kosong tetap diproses, karena uang bisa masuk untuk transaksi yang URL-nya belum sempat tersimpan, bagian 4.1): tidak ada → event dicatat `rejected_order_not_found` dan **422 `order_not_found`**.
4a. **Pesanan sudah `paid`** (pilihan Pemilik: A): event dicatat `ignored` dan **200** `outcome = "ignored"`, **tanpa memanggil inquiry dan tanpa memperpanjang premium** (berlaku untuk event berbeda pada pesanan yang sama). Butir 7.2 butir 1 tetap menangani balapan dua webhook bersamaan (menjawab `duplicate`).
5. **Pencocokan nominal, hanya wajib untuk status `paid`** (C-1): `amountIdr` pada webhook harus ada dan sama dengan `premium_orders.amount_idr`; bila beda atau kosong → event dicatat `rejected_amount_mismatch` dan **422 `amount_mismatch`** dengan `details[0].reason = "webhook_amount"`; pesanan **tidak berubah**. Untuk `failed`, `expired`, dan `pending`, `amountIdr` boleh kosong dan tidak dicocokkan (kolom `payment_webhook_events.amount_idr` sudah nullable; skema tidak berubah).
6. Status `pending` pada webhook: event dicatat `ignored`, 200. Status `failed` dan `expired`: diterapkan hanya bila pesanan `pending` (bagian 5; event dicatat `processed`), selain itu event dicatat `ignored`, 200. Penerapan dan pencatatan event dilakukan dalam satu transaksi.
7. Status `paid`: **inquiry ke penyedia** (`PaymentGateway::inquire`) **di luar transaksi**. Tiga kemungkinan hasil:
   - (a) **paid dan nominal sama** dengan pesanan: lanjut ke aktivasi (butir 8);
   - (b) **paid tetapi nominal berbeda**: satu-satunya **penolakan permanen**: event dicatat `rejected_inquiry_mismatch` dan **422 `amount_mismatch`** dengan `details[0].reason = "inquiry_amount"` (kode yang sama dengan butir 5; pembedanya `reason`, tanpa kode baru); pesanan tidak berubah;
   - (c) **inquiry gagal** (jaringan, batas waktu) **atau penyedia belum menyatakan paid** (pending, tidak ada, atau status lain): **503 `payment_gateway_error` tanpa mencatat event apa pun** (`details[0].reason` = `inquiry_failed` atau `inquiry_not_paid`; bukan 422), sehingga pengiriman ulang penyedia diproses utuh. Webhook bertanda tangan yang menyatakan paid **tidak boleh ditolak permanen** hanya karena inquiry belum mengonfirmasi (jeda propagasi di penyedia wajar): itu membuat kiriman ulang dianggap duplikat dan uang yang masuk tidak pernah diaktifkan, bertentangan dengan KP-3. Bila inquiry tidak pernah menyatakan paid sampai penyedia berhenti mengulang, pesanan tetap `pending` dan dapat diaktifkan kemudian oleh verifikasi saat baca (bagian 4.3, idempoten) atau diperiksa operator.
8. **Aktivasi** (bagian 7.2), yang menulis event `processed` di dalam transaksinya; lalu **200** `outcome = "processed"`.

Bentrok pada kunci unik `(gateway, event_id)` saat menulis (dua pengiriman event yang sama bersamaan) diperlakukan sebagai duplikat: transaksi yang kalah dibatalkan tanpa efek dan menjawab 200 `duplicate`.

Respons sukses: `{ "data": { "outcome": "processed" } }` (`processed`, `duplicate`, atau `ignored`). Kode respons yang diharapkan penyedia (mis. "harus 200 agar tidak diulang") dipetakan oleh adapter bila berbeda; penyesuaiannya dicatat di FEAT-PAY-004.

### 7.2 Aktivasi (satu transaksi database)
`DB::transaction` dengan penguncian baris (`lockForUpdate`) pada **pesanan** lalu **siswa**, dalam urutan tetap (pesanan, siswa) supaya dua webhook bersamaan tidak saling menimpa dan tidak deadlock. Dipanggil dari webhook (bagian 7.1) dan dari verifikasi saat baca (bagian 4.3); keduanya memakai kode yang sama:

1. Baca ulang pesanan terkunci. Sudah `paid` → batalkan tanpa efek (idempoten); webhook menjawab `outcome = "duplicate"`.
2. `from = max(T, students.premium_until)` (`premium_until` kosong dianggap T); `until = from + duration_days` (dari **salinan pada pesanan**; penambahan hari kalender UTC); karena T dan `premium_until` sudah detik penuh, `from` dan `until` juga detik penuh dan pecahan detik tidak pernah muncul atau disimpan; tulis `students.premium_until = until` (lewat query langsung, bukan `$fillable`).
3. Pesanan: `status = paid`, `paid_at = T`, `activated_from = from`, `activated_until = until`.
4. Tulis event `processed` (hanya bila aktivasi berasal dari webhook; verifikasi saat baca tidak membuat event).
5. **Setelah commit:** audit `premium_order_paid` (bagian 8), non-blocking (D-16).

Hasilnya berlaku pada request siswa berikutnya tanpa login ulang (status premium dibaca dari database lewat `PremiumResolver`, bukan JWT; Premium addendum bagian 1). Premium yang diberikan pembayaran hanya pada **tingkat siswa**; tingkat kelas dan sekolah tidak disentuh.

## 8. Audit

Aksi baru pada `audit_logs` (errata DB Payment bagian 2; semua ≤ 50 karakter):

| Aksi | `action` | `actor_user_id` | `target_user_id` | `entity_type` | `entity_id` |
|---|---|---|---|---|---|
| Aktivasi premium dari pembayaran (webhook atau verifikasi saat baca) | `premium_order_paid` | **`users.id` siswa pembayar** (KP-1) | `users.id` siswa | `premium_order` | `premium_orders.id` |
| Super Admin membuat paket | `premium_plan_create` | Super Admin | `null` | `premium_plan` | `premium_plans.id` |
| Super Admin mengubah paket | `premium_plan_update` | Super Admin | `null` | `premium_plan` | `premium_plans.id` |

- **Aksi SYSTEM tanpa aktor manusia:** `audit_logs.actor_user_id` adalah `NOT NULL` (belum diputuskan sejak FEAT-DOC-001). Rekomendasi KP-1: aktor = **siswa pembayar**, tanpa perubahan skema; nama aksi `premium_order_paid` menandai bahwa ini hasil pembayaran, bukan tindakan manual siswa.
- Pembuatan pesanan oleh siswa **tidak** diaudit (riwayatnya adalah tabel `premium_orders` sendiri). Event webhook yang ditolak tidak masuk `audit_logs`; ia ada di `payment_webhook_events`.
- Pengurangan `premium_until` untuk refund memakai audit yang sudah ada: `student_premium_update` (Premium addendum bagian 5).
- Penulisan audit tetap non-blocking dan dilakukan setelah transaksi commit. Nilai sebelum dan sesudah tidak dicatat (sama dengan addendum Premium), kecuali `activated_from` dan `activated_until` pada pesanan.

## 9. Kode galat baru (untuk katalog §9, bagian B kode domain)

| `error.code` | HTTP | Dipicu saat |
|---|---|---|
| `plan_not_available` | 422 | `POST /premium/orders`: paket ada tetapi nonaktif |
| `payment_gateway_error` | 502, 422, atau 503 | `POST /premium/orders`: pembuatan transaksi di penyedia gagal; **502** untuk kegagalan sementara (pesanan tetap `pending`, dipulihkan POST berikutnya), **422** untuk penolakan permanen penyedia (pesanan `failed`; klasifikasi di bagian 11). **503** pada `POST /premium/orders` dan `POST /webhooks/payment` bila `fake` tidak dilayani (bagian 10) dan pada webhook paid bila inquiry gagal atau belum paid (bagian 7.1 butir 7c); dibedakan lewat `details[0].reason` (`fake_disabled`, `inquiry_failed`, `inquiry_not_paid`) |
| `invalid_signature` | 401 | `POST /webhooks/payment`: tanda tangan salah atau hilang |
| `order_not_found` | 422 | webhook: `gatewayOrderId` tidak dikenal |
| `amount_mismatch` | 422 | webhook: nominal tidak cocok dengan pesanan (`details[0].reason` = `webhook_amount` atau `inquiry_amount`); status inquiry yang belum paid **bukan** 422, melainkan 503 `payment_gateway_error` |

Kode yang sudah ada dan dipakai: `validation_failed`, `field_not_accepted`, `protected_field`, `forbidden`, `unauthorized`, `not_found`, `rate_limit_exceeded`. §9 (tabel status) menambah baris **502 — dependensi eksternal (penyedia pembayaran) gagal** dan **503 — dipakai webhook agar penyedia mengulang** (perubahan kecil pada tabel status HTTP).

## 10. Keamanan dan data

- Kunci penyedia (sandbox dan production) dan rahasia webhook **hanya dari env**; tidak ada di repo, log, respons, atau `.env.example` selain nama variabel kosong. Nama variabel generik: `PAYMENT_GATEWAY` (`fake` atau kode penyedia), `PAYMENT_ORDER_TTL_MINUTES` (bawaan 1440), `PAYMENT_RETURN_URL`, serta khusus `fake`: `PAYMENT_FAKE_ENABLED` dan `PAYMENT_FAKE_WEBHOOK_SECRET`; variabel spesifik penyedia ditulis di FEAT-PAY-004.
- Tidak ada data kartu, nama atau kontak pembayar, atau payload mentah webhook di database dan log. `payment_webhook_events` hanya menyimpan field netral (errata DB).
- `payment_url` adalah URL milik penyedia; dikembalikan hanya kepada pemilik pesanan dan Super Admin, dan hanya saat `pending`.
- **`FakeGateway` pada endpoint publik (T-2, T-2b):** `PAYMENT_GATEWAY=fake` tidak boleh membuka premium tanpa pembayaran. (1) **`fake` hanya dilayani bila `PAYMENT_GATEWAY=fake` DAN `PAYMENT_FAKE_ENABLED=true` DAN `PAYMENT_FAKE_WEBHOOK_SECRET` terisi**; selain itu pembuatan pesanan dan webhook dijawab **503 `payment_gateway_error` (`details[0].reason = fake_disabled`) tanpa efek**. `APP_ENV` **tidak** dipakai sebagai pembeda: Preview juga `APP_ENV=production` (`Dockerfile.vercel`, `docs/ops/vercel-deploy.md`, `docs/ops/security-001-env.md`), dan mengubah `APP_ENV` Preview akan melemahkan SECURITY-001. (2) `FakeGateway::verifyWebhook` **tetap memverifikasi tanda tangan** (HMAC-SHA256 atas body mentah, header `X-Fake-Signature`, rahasia dari `PAYMENT_FAKE_WEBHOOK_SECRET`, perbandingan `hash_equals`); bila rahasia kosong, `fake` **tidak dilayani sama sekali** (503 `payment_gateway_error`, `details[0].reason = fake_disabled`, sesuai butir (1) dan SoT-Amendment bagian 9), bukan 401; bila `fake` dilayani penuh (tiga syarat terpenuhi), event dengan tanda tangan salah atau hilang ditolak 401 `invalid_signature`; test memakai rahasia acak sendiri. (3) **`PAYMENT_FAKE_ENABLED` hanya diisi pada scope Preview di Vercel**, tidak pada Production. (4) **Runbook rilis (FEAT-RELEASE-001)** memeriksa bahwa Production tidak memuat `PAYMENT_GATEWAY=fake` maupun `PAYMENT_FAKE_ENABLED`, dan bahwa Preview tidak menunjuk database Production begitu uang sungguhan masuk (keputusan Pemilik: database pengujian terpisah dari database sebenarnya). (5) `.env.example` hanya memuat nilai lokal: `PAYMENT_GATEWAY=fake` dan `PAYMENT_FAKE_WEBHOOK_SECRET=` (kosong); `PAYMENT_FAKE_ENABLED` **tidak dicantumkan** (diisi secara sadar pada lokal atau Preview).
- Endpoint webhook publik: **review keamanan oleh Orang 2** (catatan board FEAT-PAY-002). Tidak ada CORS, tanpa JWT, throttle per IP, verifikasi tanda tangan sebelum tulis apa pun.
- Tidak ada penjadwal, tidak ada antrean; satu-satunya kerja di luar request adalah panggilan HTTP ke penyedia.
- Rilis: migration tabel pembayaran jalan **sebelum** deploy kode (pola F-31, errata DB Payment bagian 4). Domain production HTTPS yang stabil dibutuhkan untuk webhook (FEAT-HOST-001).

## 11. Antarmuka `PaymentGateway` (acuan implementasi, bukan kontrak HTTP)

Tiga operasi, semuanya netral terhadap penyedia; `FakeGateway` (FEAT-PAY-001) dan adapter nyata (FEAT-PAY-004) lolos **test kontrak yang sama**, termasuk: `createTransaction` idempoten per `gatewayOrderId` (bagian 4.1), klasifikasi kegagalan di bawah, `verifyWebhook` menolak tanda tangan salah, dan `FakeGateway` hanya dilayani dengan tiga syarat pada bagian 10:

| Operasi | Masukan | Hasil |
|---|---|---|
| `createTransaction` | `gatewayOrderId`, `amountIdr`, `expiresAt`, deskripsi pendek tanpa data pribadi, `returnUrl` | `paymentUrl`, `gatewayReference` (opsional), `expiresAt` yang berlaku di penyedia (tidak melebihi `expires_at` pesanan) |
| `verifyWebhook` | body mentah, header | objek netral (bagian 7.1 butir 2), atau kegagalan verifikasi |
| `inquire` | `gatewayOrderId` | `status` (`paid`, `failed`, `expired`, `pending`), `amountIdr`, `gatewayReference` |

Batas waktu panggilan keluar pendek (bawaan 3 detik); kegagalan jaringan **tidak** boleh mengubah status pesanan.

**Klasifikasi kegagalan `createTransaction` (kewajiban adapter; satu aturan untuk `FakeGateway` dan adapter nyata):**

| Jenis | Kejadian di penyedia | Akibat |
|---|---|---|
| **Penolakan permanen** (`GatewayRejectedException`) | respons **4xx validasi atas transaksi itu** (mis. nominal di bawah minimum, data transaksi tidak valid) | pesanan `failed` (`gateway_rejected`); POST menjawab **422 `payment_gateway_error`** |
| **Sementara** (bukan penolakan terhadap transaksi) | timeout, 5xx, kegagalan jaringan, serta **401, 403, dan 429** dari penyedia (masalah konfigurasi atau pembatasan laju, bukan penolakan terhadap transaksi tertentu) | pesanan tetap `pending` tanpa `payment_url`; POST menjawab **502 `payment_gateway_error`**; dipulihkan POST berikutnya (idempoten) atau berakhir `expired` |

**Konsekuensi yang diterima:** kunci server yang salah (401 atau 403 dari penyedia) membuat pesanan tetap `pending` dengan 502 sampai `expires_at`; kesalahan konfigurasi itu terlihat sebagai lonjakan 502 dan diperbaiki operator, dan tidak menandai pesanan siswa sebagai `failed`. Test kontrak adapter diwajibkan untuk **kedua jalur** (4xx validasi menjadi penolakan permanen; timeout, 5xx, 401, 403, 429 menjadi sementara) dan dijalankan terhadap `FakeGateway` dan setiap adapter nyata.

## 12. Keputusan Pemilik atas KP-1 s/d KP-8 (5 Des 2026: setuju semua rekomendasi)

| ID | Pertanyaan | Keputusan (dipakai pada dokumen ini) | Alternatif yang tidak dipilih |
|---|---|---|---|
| **KP-1** | Aktor audit untuk aksi SYSTEM (webhook), karena `actor_user_id` NOT NULL | **A:** aktor = siswa pembayar; tanpa perubahan skema; aksi `premium_order_paid` | B: `actor_user_id` dibuat nullable lewat errata (preseden F-31); aktor kosong = sistem |
| **KP-2** | Masa berlaku pesanan `pending` (TTL) | **24 jam**, dari konfigurasi (`PAYMENT_ORDER_TTL_MINUTES`); adapter meneruskan ke penyedia | durasi lain |
| **KP-3** | Pembayaran yang masuk untuk pesanan `expired` atau `failed` (penyedia mengonfirmasi paid) | **Aktifkan** (uang masuk = premium aktif) | tolak dan tandai untuk refund manual |
| **KP-4** | Satuan durasi paket | **Hari tetap** (`duration_days`: 30 dan 365); sederhana dan mudah diuji | bulan kalender |
| **KP-5** | Siswa membuat pesanan `pending` kedua untuk paket yang sama | **Kembalikan pesanan yang ada** (200) | tolak 409 |
| **KP-6** | Siswa yang sudah premium lewat kelas atau sekolah boleh membeli | **Boleh** (memperpanjang tingkat siswa; FE boleh memberi peringatan) | tolak bila premium efektif masih aktif |
| **KP-7** | Penandaan refund pada pesanan | **Tidak ada pada v1** (DF-21 apa adanya: Super Admin hanya mengurangi `premium_until`; pesanan tetap `paid`) | status atau label `refunded` oleh Super Admin |
| **KP-8** | Audit perubahan paket oleh Super Admin | **Ya** (`premium_plan_create`, `premium_plan_update`; menyangkut uang) | tanpa audit |

**Keputusan tambahan Pemilik (revisi 3, 5 Des 2026; tercatat di SoT-Amendment bagian 9):** (a) **pembeda `fake` memakai `PAYMENT_FAKE_ENABLED`** (usulan Orang 1, T-2b), bukan `APP_ENV` (bagian 10); (b) **pesanan `paid` yang menerima webhook `paid` lagi** dicatat `ignored`, dijawab 200, tanpa inquiry dan tanpa memperpanjang (pilihan A; bagian 7.1 butir 4a); (c) **database pengujian terpisah dari database sebenarnya**; (d) penamaan **KP-1 s/d KP-8** menggantikan K-1 s/d K-8 milik FEAT-DOC-003 (K-1 s/d K-4 milik FEAT-DOC-001, SoT-Amendment bagian 6, tidak berubah).

Keputusan teknis yang saya ambil dan **bukan** keputusan bisnis (mohon dikonfirmasi reviewer): body `POST /premium/orders` menolak field selain `plan_id` (422 `field_not_accepted`); paket tanpa paginasi; kedaluwarsa dipersistenkan secara malas saat baca; verifikasi ke penyedia saat `GET /orders/{id}` (60 detik dan 30 detik); event webhook hanya dicatat bila tanda tangan terverifikasi; payload mentah tidak disimpan; kode respons webhook (401, 422, 503, 200); throttle 10 per menit per akun dan 120 per menit per IP; `price_idr` minimum 1; urutan penguncian pesanan lalu siswa; (revisi 2) kegagalan sementara membuat transaksi membiarkan pesanan `pending` tanpa URL dan memulihkannya lewat POST berikutnya; inquiry belum-paid dijawab 503 (bukan penolakan permanen); `FakeGateway` bertanda tangan HMAC dan hanya dilayani bila `PAYMENT_GATEWAY=fake`, `PAYMENT_FAKE_ENABLED=true`, dan rahasia terisi (revisi 3; `APP_ENV` bukan pembeda); kegagalan 401, 403, 429 dari penyedia diklasifikasi sementara.

## 13. Test yang diwajibkan (acuan reviewer)

**FEAT-PAY-001** (semua dengan `FakeGateway`, tanpa jaringan):
- paket: Student melihat hanya paket aktif; Super Admin semua; HM dan Teacher 403; tanpa token 401; `POST`/`PATCH` hanya Super Admin; `code` tidak berubah (`protected_field`); kode ganda 422; perubahan harga tidak mengubah pesanan lama; audit `premium_plan_*` hanya bila berubah;
- `POST /premium/orders`: hanya Student (SA, HM, Teacher 403); nominal dibaca dari database dan field `amount` ditolak 422 `field_not_accepted`; paket nonaktif 422 `plan_not_available`; `plan_id` tidak ada 422; **permintaan ganda serentak menghasilkan satu pesanan** (200 untuk yang kedua); pesanan `pending` kedaluwarsa tidak dipakai ulang dan pesanan baru dibuat; kegagalan sementara gateway → 502 dan pesanan tetap `pending` tanpa URL, **POST berikutnya mengulang `createTransaction` (idempoten) dan mengisi URL tanpa membuat transaksi kedua**, pesanan tanpa URL yang tidak pulih berakhir `expired`; penolakan permanen gateway → `failed` (`gateway_rejected`) dan 422; `createTransaction` idempoten pada test kontrak; throttle 429;
- `GET /premium/orders`: Student hanya milik sendiri, Super Admin semua dengan filter; paginasi; `pending` lewat `expires_at` tampil `expired` dan tersimpan `expired`; `payment_url` hanya saat `pending`; field Student tidak memuat rujukan penyedia;
- `GET /premium/orders/{id}`: pesanan siswa lain 404; verifikasi saat webhook tertunda (paid dari inquiry mengaktifkan premium sekali; gateway tidak terjangkau tidak menjadi galat);
- tidak ada rahasia di respons dan log; `$fillable` tidak memuat `premium_until`.

**FEAT-PAY-002**:
- tanda tangan salah → 401 `invalid_signature`, tanpa baris event dan tanpa efek;
- webhook yang sama dua kali → premium diperpanjang **sekali** (diuji); event berbeda untuk pesanan yang sama yang sudah `paid` juga tidak memperpanjang;
- `order_not_found` dan `amount_mismatch` → 422, event dicatat, pesanan tidak berubah; inquiry tidak cocok ditolak; **inquiry gagal ATAU belum paid → 503 tanpa baris event, dan pengiriman ulang event yang sama diproses utuh dan mengaktifkan premium sekali; hanya nominal inquiry yang berbeda ditolak permanen (422, `rejected_inquiry_mismatch`)**;
- urutan terbalik: `failed`/`expired`/`pending` setelah `paid` tidak menurunkan status; `paid` setelah `expired` atau `failed` mengaktifkan (KP-3);
- perpanjangan: dari `max(T, premium_until siswa)` ditambah durasi salinan; siswa dengan `premium_until` lewat memakai T; bayar lagi sebelum habis menambah dari akhir lama; `activated_from`/`activated_until` benar;
- **dua webhook bersamaan** untuk pesanan yang sama tidak saling menimpa (penguncian pesanan lalu siswa);
- premium aktif pada request siswa berikutnya dengan token yang sama; kelas dan sekolah tidak berubah;
- audit `premium_order_paid` dengan aktor siswa, `target_user_id`, `entity_type = premium_order`, `entity_id`; audit gagal tidak membatalkan aktivasi;
- throttle webhook; body mentah dipakai untuk verifikasi; tidak ada payload atau rahasia di log;
- **`FakeGateway` (T-2, T-2b), tiga test menggantikan test "fake dengan `APP_ENV=production`":** (1) tanpa `PAYMENT_FAKE_ENABLED` → **503** untuk pembuatan pesanan **dan** webhook, tanpa efek; (2) flag aktif tetapi rahasia kosong → **503 `fake_disabled`** untuk pembuatan pesanan **dan** webhook, tanpa efek (rahasia terisi termasuk syarat dilayani; SoT-Amendment bagian 9); (3) flag aktif, rahasia terisi, tanda tangan benar → **diproses**. Tambahan: dengan `fake` dilayani penuh (tiga syarat terpenuhi), webhook tanpa tanda tangan atau dengan tanda tangan salah → 401 tanpa efek.
- **N-1:** webhook untuk pesanan `pending` yang `payment_url`-nya masih kosong tetap diproses (pesanan dicari lewat `gatewayOrderId`).
- **C-2 / pilihan A:** webhook `paid` kedua dengan `event_id` berbeda untuk pesanan yang sudah `paid` → `ignored` dan 200, **inquiry tidak dipanggil**, premium **tidak bertambah**, baris event `ignored` **tercatat**; dua webhook `paid` bersamaan untuk pesanan yang sama memperpanjang sekali (balapan, `duplicate`).
- **C-1:** webhook `failed`/`expired`/`pending` tanpa `amountIdr` diterapkan atau diabaikan sesuai bagian 5 (tidak ditolak 422); webhook `paid` tanpa `amountIdr` → 422 `amount_mismatch` (`webhook_amount`).
- **Klasifikasi adapter (bagian 11):** test kontrak untuk kedua jalur (penolakan permanen dan sementara), pada `FakeGateway` dan adapter nyata.

## 14. Untuk penggabungan ke API Contract v1.4

Bab baru "Premium dan pembayaran": §3 s/d §8 di atas. §9: lima kode baru (bagian 9) dan dua baris status (502, 503). Daftar endpoint: `GET /premium/plans`, `POST /premium/plans`, `PATCH /premium/plans/{id}`, `POST /premium/orders`, `GET /premium/orders`, `GET /premium/orders/{id}`, `POST /webhooks/payment` (publik). Matrix: baris #78 s/d #82 dan Business Rules 32 s/d 35 sudah ada di `Authorization_Matrix_ANAKTUMBUH_v5_4_DRAF_2.xlsx` (bagian 15).

## 15. Dampak ke Matrix

Baris berikut **sudah ditambahkan** ke `Authorization_Matrix_ANAKTUMBUH_v5_4_DRAF_2.xlsx` (revisi 2 dari v5.4 DRAF; status baris `DRAF (FEAT-DOC-003)`; baris #1 s/d #77 tidak berubah). Isi sel tabel ini sama dengan berkas Matrix.

| # | Resource | Action | SA | HM | Teacher | Student | Scope | Catatan ringkas |
|---|---|---|---|---|---|---|---|---|
| 78 | Premium Plan (pembayaran) | List Paket Premium | ALLOW | DENY | DENY | ALLOW | Global; Student hanya paket aktif | Student non-premium boleh (tanpa `premium_required`). |
| 79 | Premium Plan (pembayaran) | Create / Update Paket Premium | ALLOW | DENY | DENY | DENY | Global (Super Admin) | Tanpa DELETE; `code` tetap; audit (KP-8). |
| 80 | Premium Order | Create Order (diri sendiri) | DENY | DENY | DENY | OWN | Student own | Nominal dari database; throttle; pesanan pending dipakai ulang (KP-5). |
| 81 | Premium Order | List / View Order | ALLOW | DENY | DENY | OWN | Global (SA); Student own | Refund manual lewat #72 (KP-7). |
| 82 | Payment Webhook | Receive Payment Webhook | — | — | — | — | Publik (penyedia), tanpa JWT | Bukan kewenangan role; verifikasi tanda tangan; selain #72, satu-satunya penulis `students.premium_until` (tingkat siswa, SYSTEM). |

Business Rules baru: **#32** Pembayaran: Nominal (dari database; salinan pada pesanan). **#33** Pembayaran: Aktivasi (idempoten; `max(sekarang, premium_until siswa) + durasi`; `paid` tidak turun; uang yang masuk selalu diaktifkan, KP-3). **#34** Pembayaran: Refund (manual lewat #72; tanpa penanda refund pada v1, KP-7). **#35** Pembayaran: Data (hosted checkout; tanpa data kartu, kontak pembayar, atau payload mentah). Role Summary dan Changelog v5.4 diperbarui (entri 5 Des 2026).
