# SoT-Amendment-FEAT-DF01-DF22 (ditandatangani Pemilik 10 Des 2026, kecuali DF-20 dan DF-22 yang masih terbuka)

**Tanggal draf:** 1 Des 2026 · **Pemilik project:** Faisal Nisrina (Pemilik = Orang 2) · **Persetujuan:** hanya Pemilik (DF-02; pemilik produk tidak diminta) · **Board:** Task Board Fitur KartuQR Premium Pembayaran v1.2 (DRAF)

Berkas ini mencatat keputusan fitur: kartu QR siswa, kolom kecamatan dan kabupaten sekolah, premium tiga tingkat, dan pembayaran otomatis. Keputusan berstatus **DIPUTUSKAN** bila dijawab Pemilik di percakapan 1 Des 2026; menjadi berlaku setelah bagian 5 ditandatangani. Keputusan berstatus **DITUNDA** sengaja ditunda Pemilik dan menahan rilis pembayaran. Keputusan berstatus **USULAN** belum dijawab.

## 1. Keputusan yang sudah dijawab

| ID | Keputusan | Task terdampak |
|---|---|---|
| DF-01 | Kedua fitur masuk **sebelum go-live**, termasuk pembayaran otomatis (DF-18). Go-live bisa tertunda. SECURITY-001 ditandatangani pada commit akhir yang sudah memuat fitur dan pengujian gerbang diulang. | FEAT-RELEASE-001, DEPLOYMENT-001 |
| DF-02 | Cukup Pemilik yang menyetujui. | FEAT-DECISION-001 |
| DF-03 | Opsi B: BE hanya mengirim data kartu; FE menggambar QR dan mencetak (A4). Tanpa dependensi composer baru. | FEAT-QR-001, FE-QR-003 |
| DF-04 | Kartu sekelas hanya untuk siswa aktif yang belum pernah punya QR. Kartu satuan (QR hilang, siswa baru) lewat endpoint regenerate yang sudah ada. Tidak ada mode "cetak ulang semua". | FEAT-QR-001, FE-QR-001, FE-QR-006 |
| DF-05 | Satu transaksi (gagal = tidak ada token berubah). Audit memakai action `qr_regenerate`. | FEAT-QR-001 |
| DF-06 | Isi kartu: judul "Kartu laporan kebiasaan anak hebat", nama, kelas, nama SD, nama kecamatan, QR. Tanpa NISN, foto, logo. Kecamatan = kolom baru `schools.kecamatan` (nullable) yang diisi Super Admin sekali. | FEAT-SCHOOL-001, FE-QR-003, FE-SCH-001 |
| DF-07 | `POST /rombels/{rombel_id}/qr-cards`, Teacher di rombelnya saja, `no-store`, throttle 5 per menit. | FEAT-QR-001 |
| DF-08 | Premium di tiga tingkat: siswa, rombel, sekolah (`premium_until`). Siswa premium bila salah satunya masih aktif. | FEAT-PREM-001 |
| DF-09 | Hanya Super Admin yang mengubah; pengecualian: pembayaran mandiri oleh sistem (webhook). | FEAT-PREM-001, FEAT-PAY-002 |
| DF-10 | Non-premium boleh seluruh alur mengisi 7 kebiasaan, riwayat, panduan, dashboard ringkas. | FEAT-PREM-002 |
| DF-11 | `poin_awarded` per isian tetap tampil. Total poin, level, ranking disembunyikan. | FEAT-PREM-002 |
| DF-12 | Poin tetap dihitung untuk semua siswa. | FEAT-PREM-002 |
| DF-13 | Siswa non-premium tidak muncul di ranking yang dilihat siswa premium. Guru tetap melihat ranking seluruh siswa. | FEAT-PREM-002 |
| DF-14 | Premium punya batas akhir (bulanan atau tahunan). | FEAT-PREM-001, FEAT-PAY-001 |
| DF-15 | Galat terkunci: 403, `error.code = premium_required`. | FEAT-PREM-002 |
| DF-16 | Siswa atau orang tua diarahkan ke halaman pembayaran resmi milik penyedia (QRIS, virtual account, atau e-wallet). Tidak ada data kartu dan kontak pembayar di sistem kita. Kode memakai interface `PaymentGateway`. | FEAT-PAY-001, FEAT-PAY-004 |
| DF-17 | Dua paket: bulanan dan tahunan, di tabel `premium_plans`; Super Admin mengubah harga tanpa mengubah kode. Pembelian mandiri hanya untuk siswa; premium kelas dan sekolah tetap diatur Super Admin. | FEAT-PAY-001, FE-PAY-001 |
| DF-18 | Pembayaran otomatis dibangun **sekarang**, walau peluncuran bisa tertunda. | semua FEAT-PAY-* |
| DF-19 | Setelah pembayaran berhasil, premium langsung aktif; setelah masa berlaku habis, premium otomatis berhenti. Tanpa tagihan berulang. Bayar lagi sebelum habis menambah masa dari akhir masa lama. | FEAT-PAY-001, FEAT-PAY-002 |
| DF-21 | Refund ditangani manual oleh Super Admin lewat penyedia pembayaran; Super Admin mengurangi `premium_until`. Riwayat pesanan terlihat siswa dan Super Admin. | FEAT-PAY-001, FE-PAY-004 |

## 2. Keputusan yang ditunda atau masih terbuka

| ID | Status | Isi |
|---|---|---|
| DF-20 | **DITUNDA** (Pemilik, 1 Des 2026) | Hosting dan data untuk uang sungguhan (D-32 dan D-33). Usulan saat ditunda: paket berbayar Vercel dan Supabase, uji backup dan restore, domain production HTTPS; alternatif pindah ke VPS. Kode pembayaran tetap bisa dikerjakan dan diuji dengan sandbox, tetapi uang sungguhan tidak boleh diterima di Vercel Hobby atau Supabase Free. Harus diputuskan paling lambat sebelum FEAT-RELEASE-001, sebaiknya sebelum akun penyedia didaftarkan. |
| DF-22 | USULAN | Penyedia pembayaran: dipilih setelah membandingkan biaya, syarat akun (perlu badan usaha atau tidak), sandbox, dokumentasi webhook, dan waktu verifikasi. Menentukan adapter (FEAT-PAY-004) dan akun (FEAT-LEGAL-001). |

## 3. Dampak ke sumber kebenaran lain

**Authorization Matrix (v5.3 -> v5.4, lewat FEAT-DOC-001 dan FEAT-DOC-003):**
- #65 (School Update Name only) dan D-09: Super Admin boleh mengisi `kecamatan`.
- Baris baru: cetak kartu QR sekelas (Teacher); ubah premium siswa, rombel, sekolah (Super Admin); lihat status premium; Student non-premium DENY pada total poin, level, ranking; pesanan pembayaran (Student), daftar pesanan (Super Admin).
- **Konflik yang harus diselesaikan:** #16 (Master Rombel View: Super Admin DENY) bertabrakan dengan kebutuhan Super Admin memilih rombel untuk premium kelas. Usulan: endpoint baca khusus Super Admin, tanpa membuka CRUD rombel.
- #39 (Ranking): tambahkan perilaku penyaringan premium untuk Student.

**API Contract (addendum v1.3, digabung ke v1.4 saat rilis):** `POST /rombels/{id}/qr-cards`; `kecamatan` pada sekolah; `is_premium` dan `premium_until`; endpoint premium Super Admin; endpoint pembayaran dan `POST /webhooks/payment` (publik, tanpa JWT); kode galat `premium_required`.

**DB Design (errata v1.5):** `schools.kecamatan`; `premium_until` pada `students`, `rombels`, `schools`; tabel `premium_plans`, `premium_orders`, `payment_webhook_events`.

**Catatan teknis yang perlu diputuskan saat menulis dokumen:** `audit_logs.actor_user_id` NOT NULL, sehingga aksi sistem (webhook) tidak punya aktor; usulan: aktor = user siswa pembayar, dengan nama action yang disepakati (D-15).

**Keputusan Deployment yang terdampak:**
- **D-33** (Vercel Hobby, non-komersial, "selama tidak ada yang mendapat uang dari proyek ini"): tidak berlaku bila pembayaran dibuka.
- **D-32** (Supabase Free, tanpa backup otomatis, hanya data uji): tidak boleh menyimpan transaksi uang.
- **D-37 dan SECURITY-001:** tanda tangan penerimaan risiko merujuk commit akhir yang memuat fitur.
- Task DEPLOY-* lain tidak berubah.

## 4. Prasyarat non-kode untuk pembayaran

Akun gateway terverifikasi (FEAT-LEGAL-001), pertimbangan hukum dan pajak oleh pihak yang berwenang, syarat layanan, kebijakan privasi (pengguna adalah anak SD), kebijakan refund, dan hosting berbayar (FEAT-HOST-001). Hal-hal ini bukan pekerjaan kode dan bisa menunda go-live.

## 5. Persetujuan

| Keputusan | Disetujui oleh | Tanggal |
|---|---|---|
| DF-01 s/d DF-19 dan DF-21 (bagian 1) | Faisal Nisrina (Pemilik = Orang 2) | 10 Des 2026 |
| DF-20 dan DF-22 (bagian 2, setelah dijawab) | Faisal Nisrina (Pemilik = Orang 2) | ______ |

**DF-20 dan DF-22 sengaja TIDAK ditandatangani:** keduanya belum dijawab (K7: dipicu terpenuhinya syarat, bukan tanggal kalender), sehingga baris itu tetap kosong sampai Pemilik menjawabnya.

## 6. Penegasan Pemilik atas butir K-1 sampai K-4 (1 Des 2026, dilaporkan; ditandatangani Pemilik 10 Des 2026)

Butir ini muncul saat FEAT-DOC-001 ditulis (lihat `FEAT-DOC-001.md` bagian 3) dan menyempurnakan keputusan di bagian 1.

| Butir | Penegasan | Hubungan dengan bagian 1 |
|---|---|---|
| K-1 | Nama action audit: `student_premium_update`, `rombel_premium_update`, `school_premium_update`. | Menggantikan nama `premium_update` pada DF-09. |
| K-2 | `premium_until` yang sudah lewat tetap diterima; premium dianggap tidak aktif. | Menegaskan DF-14. |
| K-3 | Audit untuk rombel dan sekolah wajib mencatat identitas entitas yang diubah. | Menambah kewajiban pada DF-08 dan DF-09: `audit_logs` mendapat kolom `entity_type` dan `entity_id` (perubahan skema; task FEAT-AUDIT-001). Mengubah catatan "gap diterima" (D-16) khusus untuk aksi baru ini. |
| K-4 | Tidak ada pembatasan horizon tanggal berakhirnya premium. | Menegaskan DF-14. |

**Persetujuan bagian 6:**

| Keputusan | Disetujui oleh | Tanggal |
|---|---|---|
| K-1 s/d K-4 (bagian 6; FEAT-DOC-001) | Faisal Nisrina (Pemilik = Orang 2) | 10 Des 2026 |

## 7. Penegasan Pemilik: kabupaten pada kartu QR (2 Des 2026, dilaporkan; ditandatangani Pemilik 10 Des 2026)

Menyempurnakan DF-06 (bagian 1 tidak diubah). Isi kartu menjadi: judul "Kartu laporan kebiasaan anak hebat", nama siswa, kelas, nama SD, **nama kecamatan, nama kabupaten**, dan QR; tetap tanpa NISN, foto, dan logo.

| Hal | Penegasan |
|---|---|
| Data | Kolom baru `schools.kabupaten` (`varchar(100)`, nullable), diisi Super Admin, paralel dengan `schools.kecamatan`. Sekolah lama `NULL`. |
| Nilai | Teks bebas. Karena sekolah di wilayah kota tidak berada di "kabupaten", nilai ditulis lengkap dengan jenisnya (`Kabupaten Bandung`, `Kota Bandung`) dan label FE "Kabupaten/Kota". |
| Hak akses | Super Admin saja, pada `POST /schools` dan `PATCH /schools/{id}`. Amandemen D-09 dan Matrix #65 (DF-06) kini mencakup `kecamatan` dan `kabupaten`. Matrix #71 menjadi "Update School Kecamatan & Kabupaten". |
| Audit | Action baru `school_kabupaten_update` (pola D-15, hanya bila berubah) dengan identitas sekolah (`entity_type = school`, `entity_id`, K-3). |
| Cakupan tugas | Tidak ada task backend baru: FEAT-SCHOOL-001 mencakup kedua kolom dalam satu migration. Tugas FE: FE-SCH-001, FE-QR-001, FE-QR-003. |

**Persetujuan bagian 7:**

| Keputusan | Disetujui oleh | Tanggal |
|---|---|---|
| Penegasan kabupaten pada kartu QR (bagian 7) | Faisal Nisrina (Pemilik = Orang 2) | 10 Des 2026 |

## 8. Penegasan Pemilik: penguncian baris pada kartu QR sekelas (disahkan Pemilik; ditandatangani Pemilik 10 Des 2026)

Menyempurnakan DF-05 (satu transaksi, gagal = tidak ada token berubah) dan DF-07 (endpoint kartu QR sekelas). Bagian 1 tidak diubah. Penguncian ini semula keputusan teknis Orang 1 di luar spesifikasi (`docs/team-log/FEAT-QR-001.md`, bagian "Keputusan di luar spesifikasi"); Pemilik menerimanya dan bagian ini mencatatnya sebagai keputusan.

| Hal | Penegasan |
|---|---|
| Masalah yang ditutup | Dua permintaan `POST /rombels/{rombel_id}/qr-cards` yang hampir bersamaan pada rombel yang sama (klik ganda lewat dua tab, atau dua guru) tidak boleh sama-sama menerbitkan token untuk siswa yang sama dan saling membatalkan token yang baru dibuat. |
| Kunci | Baris `students` untuk siswa roster (aktif, assignment aktif di rombel itu) dikunci dengan `FOR UPDATE`, **diurutkan menurut `id`** agar dua permintaan tidak saling menunggu dalam lingkaran (tanpa deadlock antar permintaan). |
| Hitung ulang | Kelayakan ("belum pernah punya QR") **dihitung ulang setelah kunci didapat**: siswa dan `qrToken`-nya dibaca ulang sesudah kunci, bukan sebelumnya. Bila urutannya dibalik, kunci tidak mencegah apa pun. Permintaan kedua melihat `regenerated_at` sudah terisi dan melewati siswa itu. |
| Masa kunci | Kunci dipegang sampai commit; kartu hanya dikirim untuk token yang sudah commit. |
| Audit | Satu baris `qr_regenerate` per siswa yang diterbitkan, **ditulis setelah transaksi commit** (audit yang gagal di dalam transaksi PostgreSQL membuat transaksi berstatus aborted, sehingga atomisitas tidak boleh bergantung pada audit). |
| Respons | Header `Cache-Control: no-store` (DF-07) tetap berlaku. |

**Konsekuensi yang diterima Pemilik:**
- Selama transaksi, baris siswa yang dikunci tidak bisa diubah proses lain; mis. `UPDATE students SET poin` oleh siswa yang sedang mengisi kebiasaan menunggu sebentar sampai transaksi kartu selesai.
- `POST /qr-tokens/{student_id}/regenerate` (satuan) **tidak ikut mengunci**. Regenerate satuan yang tepat bersamaan dengan kartu sekelas pada siswa yang sama dapat saling menimpa (yang terakhir menang). Tidak ditutup dalam task ini.
- Dua koneksi paralel sungguhan tidak dapat diuji di dalam `RefreshDatabase`. Yang dikunci test otomatis adalah urutan SQL (kunci sebelum `qr_tokens` dibaca ulang, urut `id`). Uji manual dua permintaan hampir bersamaan dan pengukuran waktu respons ke Supabase untuk rombel besar diserahkan ke FEAT-TEST-001 di Preview.

| Hal | Penegasan |
|---|---|
| Cakupan tugas | Tidak ada task baru. FEAT-QR-001 sudah memuat penguncian. FEAT-TEST-001 mencakup uji manual dan pengukuran di atas. |
| Dokumen yang perlu disesuaikan | `docs/addendum/FEAT-QR-001.md` (butir "Penguncian baris") dan `docs/team-log/FEAT-QR-001.md` masih menulis "menunggu konfirmasi Pemilik"; ubah menjadi "disahkan Pemilik, SoT-Amendment bagian 8". |

**Persetujuan bagian 8:**

| Keputusan | Disetujui oleh | Tanggal |
|---|---|---|
| Penguncian baris kartu QR sekelas, `FOR UPDATE` (bagian 8) | Faisal Nisrina (Pemilik = Orang 2) | 10 Des 2026 |

## 9. Keputusan pembayaran premium mandiri (FEAT-DOC-003; dijawab Pemilik 5 Des 2026, dilaporkan; ditandatangani Pemilik 10 Des 2026)

Menyempurnakan DF-16, DF-17, DF-19, dan DF-21 dan menutup "catatan teknis" aktor audit aksi sistem pada bagian 3 (bagian 1 sampai 8 tidak diubah selain penambahan baris persetujuan pada bagian 6, 7, dan 8; bagian 5 tidak diubah). Keputusan ini muncul saat FEAT-DOC-003 ditulis; teks lengkap dan dampaknya ada di `API-Contract-v1.3-Addendum-FEAT-Payment.md` (bagian 12) dan `DB-Design-v1.5-Errata-FEAT-Payment.md`. Penamaan **KP-1 sampai KP-8** dipakai agar tidak tertukar dengan K-1 sampai K-4 pada bagian 6.

| Butir | Keputusan | Alasan singkat | Alternatif yang tidak dipilih |
|---|---|---|---|
| KP-1 | Aktor audit untuk aksi SYSTEM (webhook) = **siswa pembayar**; `audit_logs.actor_user_id` tetap NOT NULL; aksi `premium_order_paid`. | Tanpa perubahan skema `audit_logs`; nama aksi menandai bahwa ini hasil pembayaran; sesuai usulan pada bagian 3. | `actor_user_id` dibuat nullable lewat errata (preseden F-31); aktor kosong = sistem. |
| KP-2 | Pesanan `pending` berlaku **24 jam**, dari konfigurasi (`PAYMENT_ORDER_TTL_MINUTES`); adapter meneruskan ke penyedia. | Mencakup metode yang masa bayarnya panjang (mis. virtual account); dapat diubah tanpa deploy. | Durasi lain. |
| KP-3 | **Uang yang benar-benar masuk selalu diaktifkan**: penyedia mengonfirmasi paid dan nominal cocok, juga untuk pesanan `expired` atau `failed`. | Uang masuk tanpa premium adalah kegagalan terburuk; kebenaran status ada di penyedia (inquiry). | Tolak dan tandai untuk refund manual. |
| KP-4 | Durasi paket dalam **hari tetap** (`duration_days`; mis. 30 dan 365). | Sederhana, mudah diuji, tanpa tepi kalender. | Bulan kalender. |
| KP-5 | Pesanan `pending` kedua untuk paket yang sama **mengembalikan pesanan yang ada** (200). | Ramah klik ganda; dijamin indeks unik parsial. | Tolak 409. |
| KP-6 | Siswa yang sudah premium lewat kelas atau sekolah **boleh membeli** (memperpanjang tingkat siswa). | Tidak memblokir pembelian yang sah; tingkat siswa berdiri sendiri dalam rumus premium. | Tolak selama premium efektif masih aktif. |
| KP-7 | **Tidak ada penanda refund** pada pesanan di v1; refund hanya lewat pengurangan `premium_until` oleh Super Admin (DF-21 apa adanya); pesanan tetap `paid`. | Menghindari fitur baru di v1. | Status atau label `refunded` oleh Super Admin. |
| KP-8 | **Perubahan paket oleh Super Admin diaudit** (`premium_plan_create`, `premium_plan_update`). | Menyangkut uang; pola D-14 (hanya bila berubah). | Tanpa audit. |

**Butir tambahan (revisi 3 FEAT-DOC-003):**

| Butir | Keputusan | Alasan singkat | Alternatif yang tidak dipilih |
|---|---|---|---|
| Pembeda `fake` (T-2b) | `FakeGateway` hanya dilayani bila `PAYMENT_GATEWAY=fake` **dan** `PAYMENT_FAKE_ENABLED=true` **dan** `PAYMENT_FAKE_WEBHOOK_SECRET` terisi; selain itu pesanan dan webhook 503 tanpa efek. `PAYMENT_FAKE_ENABLED` hanya diisi pada scope Preview Vercel; Production tidak memuat `PAYMENT_GATEWAY=fake` maupun `PAYMENT_FAKE_ENABLED`; Preview tidak menunjuk database Production begitu uang sungguhan masuk. | Preview dan Production sama-sama `APP_ENV=production` (`Dockerfile.vercel`, `docs/ops/vercel-deploy.md`), sehingga `APP_ENV` tidak dapat membedakannya; mengubah `APP_ENV` Preview akan melemahkan SECURITY-001. | `APP_ENV` sebagai pembeda; `VERCEL_ENV` sebagai cadangan opsional (belum diverifikasi tersedia di runtime Docker). |
| Pesanan `paid` menerima webhook `paid` lagi | Dicatat `ignored`, dijawab 200, **tanpa inquiry dan tanpa memperpanjang** premium (pilihan A). | Menghindari inquiry yang tidak perlu (yang bisa menjawab 503) dan perpanjangan ganda; balapan dua webhook bersamaan tetap ditangani penguncian. | Tetap memanggil inquiry pada setiap webhook `paid`. |
| Database pengujian | **Terpisah dari database sebenarnya.** | Uji dengan `fake` dan data fiktif tidak boleh tercampur dengan data nyata. | Memakai database yang sama. |

**Persetujuan bagian 9:**

| Keputusan | Disetujui oleh | Tanggal |
|---|---|---|
| KP-1 s/d KP-8 dan butir tambahan (bagian 9) | Faisal Nisrina (Pemilik = Orang 2) | 10 Des 2026 |

## 10. Penegasan Pemilik: kecamatan dan kabupaten pada profil Headmaster dan Teacher, GET /auth/me (A1; dilaporkan; ditandatangani Pemilik 10 Des 2026)

Menyempurnakan DF-06 dan DF-04 (bagian 1 dan bagian 7 tidak diubah). Kartu QR memuat nama kecamatan dan kabupaten sekolah (DF-06, bagian 7). Kartu satuan dibuat lewat `POST /qr-tokens/{student_id}/regenerate` yang hanya mengembalikan `qr_payload` (DF-04), sedangkan Teacher tidak punya jalur baca data wilayah sekolah: `GET /schools` dan `GET /schools/{id}` khusus Super Admin, dan `GET /auth/me` hanya memuat `school {id, name}`. Penegasan ini menutup celah itu. Disetujui Pemilik sebagai penegasan dokumentasi (A1); ditandatangani Pemilik 10 Des 2026.

| Hal | Penegasan |
|---|---|
| Keputusan | Pada `GET /auth/me` untuk **Headmaster dan Teacher**, objek `school` memuat empat kunci: `id`, `name`, `kecamatan`, `kabupaten`. |
| Nilai | `kecamatan` dan `kabupaten` berupa string atau `null`. **Kuncinya selalu tersedia** (sekolah yang belum diisi bernilai `null`, kunci tidak hilang). Nilai dibaca dari database pada setiap permintaan (bukan dari token), sehingga setelah Super Admin mengubahnya, `GET /auth/me` berikutnya langsung memperlihatkan nilai baru. |
| Role lain | **Respons Student dan Super Admin tidak berubah.** Student tetap `school {id, name}`; Super Admin tidak punya `school`. |
| Hak akses | `GET /schools` dan `GET /schools/{id}` **tetap khusus Super Admin**. Hak menulis atau mengubah `kecamatan` dan `kabupaten` **tetap mengikuti keputusan sebelumnya** (bagian 7, D-09, Matrix #65 dan #71: Super Admin saja). |
| Skema dan endpoint | **Tidak ada** endpoint, tabel, kolom, route, atau aksi audit baru. Kolom `schools.kecamatan` dan `schools.kabupaten` berasal dari FEAT-SCHOOL-001. |
| Kontrak API | Bentuk `GET /auth/me` (F-25, final di API Contract v1.3) **tidak ditulis ulang seolah-olah keputusan ini sudah ada sejak awal**. Perubahan ini additive (dua kunci di dalam `school` untuk Headmaster dan Teacher) dan **dicatat untuk API Contract v1.4** (FEAT-DOC-002). Kontraknya ditulis di `API-Contract-v1.3-Addendum-FEAT-Auth-Me-School.md`. |
| Alternatif yang tidak dipilih | Blok `school` pada respons regenerate (data ikut setiap panggilan dan mengubah respons endpoint yang sudah dipakai FE); endpoint baca baru (menambah permukaan API untuk dua field). |
| Tidak berubah | DF-04, DF-06, bagian 7, Matrix #16, #65, #71, dan seluruh keputusan lain di dokumen ini. |
| Cakupan tugas | FEAT-SCHOOL-002 (Orang 1; kode dan review selesai, merge menunggu persyaratan formal K2, termasuk tanda tangan bagian ini). Tugas FE: FE-QR-006 (kecamatan dan kabupaten kartu satuan). Matrix: baris #83. |

**Persetujuan bagian 10:**

| Keputusan | Disetujui oleh | Tanggal |
|---|---|---|
| Penegasan A1: kecamatan dan kabupaten pada `school` di `GET /auth/me` untuk Headmaster dan Teacher (bagian 10) | Faisal Nisrina (Pemilik = Orang 2) | 10 Des 2026 |

**Catatan pencatatan tanda tangan:** nama dan tanggal pada baris persetujuan dokumen ini dimasukkan oleh Claude Peninjau atas instruksi tertulis eksplisit Pemilik (percakapan Peninjau, 10 Des 2026). Ini bukan tanda tangan tulisan tangan; keabsahannya bertumpu pada instruksi Pemilik tersebut dan riwayat commit repo.

## 11. Keputusan DF-22 (penyedia pembayaran) dan status DF-20 (hosting produksi) (11 Des 2026)

Mengisi dua keputusan yang pada bagian 2 masih terbuka. Bagian 1 sampai 10 **tidak diubah**; teks bagian 2 (baris DF-22 berstatus USULAN) dan baris terakhir bagian 5 dibiarkan sebagai riwayat dan, untuk DF-22, **digantikan oleh bagian ini**.

| ID | Keputusan | Catatan |
|---|---|---|
| DF-22 | **DIPUTUSKAN: Midtrans** sebagai penyedia pembayaran AnakTumbuh. | Pilihan Pemilik. Perbandingan penuh antar penyedia (biaya, syarat akun, sandbox, dokumentasi webhook, waktu verifikasi) **tidak dituntaskan** sebelum memilih; penyedia lain tidak dibandingkan. **Verifikasi akun Midtrans tetap harus dilakukan** (FEAT-LEGAL-001) sebelum integrasi dipakai untuk transaksi sungguhan; syarat dokumen dan metode bayar yang dapat diaktifkan untuk jenis akun yang didaftarkan diperiksa saat pendaftaran, bukan diasumsikan di dokumen ini. |
| DF-20 | **TETAP DITUNDA**, bukan keputusan hosting produksi final. | Untuk sementara seluruh layanan tetap memakai paket gratis. Peningkatan ke paket berbayar atau infrastruktur produksi menjadi pekerjaan terpisah yang dibahas setelah Pemilik menetapkan pilihan hosting. |

**Yang tidak berubah (tetap berlaku):**
- Uang sungguhan tidak boleh diterima di Vercel Hobby atau Supabase Free (D-32, D-33; bagian 2 DF-20). Selama DF-20 tertunda, pembayaran sungguhan **tidak dibuka**.
- Pemisahan database: Preview tidak menunjuk database Production, dan database pengujian terpisah dari database sebenarnya (bagian 9).
- `PAYMENT_FAKE_ENABLED` hanya pada scope Preview; Production tidak memuat `PAYMENT_GATEWAY=fake` maupun `PAYMENT_FAKE_ENABLED` (bagian 9).
- DF-20 harus diputuskan paling lambat sebelum FEAT-RELEASE-001 (bagian 2).

**Dampak ke task:**
- FEAT-PAY-004: adapter yang dibangun adalah adapter **Midtrans**; mulai setelah FEAT-PAY-001, FEAT-PAY-002, dan akun sandbox dari FEAT-LEGAL-001 tersedia (dependency tidak berubah).
- FEAT-LEGAL-001: dapat dimulai (menunggu DF-22 sudah terpenuhi); verifikasi akun Midtrans termasuk lingkupnya.
- FEAT-HOST-001 dan FEAT-RELEASE-001: tetap menunggu DF-20.
- FEAT-PAY-001 dan FEAT-PAY-002 (FakeGateway) dan FEAT-PAY-003 (uji sandbox) tidak terpengaruh.

**Persetujuan bagian 11:**

| Keputusan | Disetujui oleh | Tanggal |
|---|---|---|
| DF-22: Midtrans; DF-20: tetap ditunda (bagian 11) | Pemilik (peran dipegang pengembang backend tunggal) | 11 Des 2026 |

**Catatan pencatatan:** baris persetujuan ini ditulis oleh Claude atas instruksi tertulis eksplisit Pemilik dalam percakapan 11 Des 2026. Ini bukan tanda tangan tulisan tangan; keabsahannya bertumpu pada instruksi tersebut dan riwayat commit repo. Kolom nama sengaja tidak diisi nama pribadi; isi bila diperlukan.
