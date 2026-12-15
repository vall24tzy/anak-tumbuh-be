# FEAT-REVIEW-001 — Hasil pemeriksaan pembanding FEAT-PAY-001 dan FEAT-PAY-002

**Tanggal:** 13 Des 2026 · **Pemeriksa:** Claude (akun pembanding), atas permintaan pengembang backend (satu orang, sekaligus pemilik proyek) · **Sifat:** pembacaan kode ditambah test pembanding di sandbox. Bukan validasi lokal.

## Ruang lingkup

Catatan ini adalah **hasil pemeriksaan pembanding untuk FEAT-PAY-001 dan FEAT-PAY-002 saja** (termasuk keamanan webhook), sebagai bagian dari FEAT-REVIEW-001. Catatan ini **tidak menyatakan seluruh FEAT-REVIEW-001 selesai.** FEAT-PAY-004, integrasi Midtrans, dan pengujian di Preview adalah pekerjaan terpisah dan tidak tercakup di sini.

## Dasar pemeriksaan (cabang dan commit)

| Berkas / cabang | Commit yang diperiksa | Head aktual saat dicatat | Keterangan |
|---|---|---|---|
| PAY-001: `feat/pay-001` | `c3b0aa9` | `c3b0aa9` | Basis cabang: `feat/prem-001`. Memuat commit `c3b0aa9` (pesan commit: "N-1 test balapan dan update payment_url, N-2 batas minimum saat transaksi dibuat"), termasuk `min_amount_idr`. Label N-1 dan N-2 di sini adalah label pesan commit itu dan **berbeda** dari N-1 dan N-2 pada review FEAT-DOC-003 yang dirujuk di tabel review. |
| PAY-002: `feat/pay-002` | `6ab900d` (kode dan test yang dibaca dan dijalankan) | `ed06979` | `ed06979` hanya menambah 2 baris di `docs/team-log/FEAT-PAY-002.md`. Kode, route, config, migration, test, dan composer **identik** dengan `6ab900d` (dibuktikan dengan `git diff`). |
| Contract Payment: `feat/doc-003` | `d414ece` | `36ef6c1` | Commit sesudahnya hanya mengubah `docs/team-log/FEAT-DOC-003.md`; kontrak tidak berubah. |
| Matrix dan SoT | Matrix v5.4 DRAF_2 baris #78 sampai #82; `SoT-Amendment-FEAT-DF01-DF22.md` bagian 9 dan 11 | | |

**Hubungan PAY-001 dan PAY-002:** `feat/pay-002` berangkat dari `17bb077` dan **belum mengandung kode PAY-001 dari `c3b0aa9`**. `17bb077` adalah leluhur kedua cabang. Commit `ed06979` hanya memperbarui team log (menegaskan bahwa hasil test lokal PAY-002 berbasis `17bb077`, bukan gabungan dengan `c3b0aa9`); itu **bukan** integrasi kode PAY-001 ke PAY-002.

## Hasil dan status integrasi

- **Pemeriksaan pembanding selesai untuk ruang lingkup PAY-001 dan PAY-002.**
- **Tidak ada temuan pemblokir.** Kesimpulan ini **hanya berlaku untuk ruang lingkup pemeriksaan ini**; ini bukan jaminan bahwa seluruh sistem pembayaran siap produksi.
- Pemeriksaan PAY-001 dan PAY-002 konsisten dengan Contract Payment revisi 3, SoT-Amendment FEAT bagian 9 dan 11, dan Matrix #78 sampai #82 yang diperiksa, untuk butir yang tersedia di masing-masing cabang (batas minimum `min_amount_idr` hanya ada di PAY-001, lihat butir 3b).
- **Belum ada merge aktual** `feat/pay-002` dengan `c3b0aa9`. Prediksi `git merge-tree` menunjukkan bersih (hanya `config/payment.php` yang diubah kedua sisi, tergabung otomatis).
- **Belum ada verifikasi hasil pengujian pada cabang gabungan di komputer lokal.**
- Risiko yang masih menunggu Preview dan FEAT-PAY-004 dicatat sebagai tindak lanjut (bagian di bawah), bukan sebagai pemblokir untuk pemeriksaan ini.

## Hasil pengujian (tiga hasil terpisah, jangan dicampur)

| # | Hasil | Angka | Asal dan batasnya |
|---|---|---|---|
| 1 | **PAY-002, lokal** | 854 passed | Dikutip dari team log PAY-002 (berbasis `17bb077`). Merupakan hasil pengujian lokal yang dilaporkan pengembang. Tidak dijalankan atau diverifikasi secara independen oleh pemeriksa. |
| 2 | **PAY-002, sandbox** (`6ab900d`) | 846 passed, 8 gagal (5407 assertions); total 854 | Pembanding saja. Delapan yang gagal adalah test lingkungan sandbox (`Deploy\TrustedProxies*Test` dan `Security\EnforceHttpsTest`), **bukan test yang lulus** dan bukan kegagalan kode. Pada folder `tests/Feature/Payment` sendiri: 100 passed (656 assertions). |
| 3 | **Pohon gabungan virtual** `feat/pay-002` + `c3b0aa9`, sandbox | 109 Payment tests passed, 699 assertions | Hanya folder `tests/Feature/Payment`, bukan suite penuh. Pohon dibuat dari hasil `git merge-tree` menjadi commit sementara tanpa referensi di folder sementara sandbox. **Ini hasil sandbox pada pohon gabungan virtual: bukan hasil pengujian lokal dan bukan bukti bahwa kedua cabang sudah di-merge.** Selisih 9 test terhadap hasil 2 berasal dari `PremiumOrderRaceAndMinimumTest`. |

Lingkungan sandbox: PHP 8.3.6, PostgreSQL 16, `vendor/` dari `composer.lock`. Tidak ada yang dijalankan terhadap penyedia pembayaran nyata.

## Tabel review

Hasil: Sesuai / Tidak sesuai / Tidak diperiksa. Rujukan baris untuk `feat/pay-002` pada `6ab900d`.

| # | Butir | Hasil | Bukti |
|---|---|---|---|
| 1 | HMAC-SHA256 atas body mentah, `hash_equals`, rahasia kosong menolak semua event; `fake` hanya dilayani bila `PAYMENT_GATEWAY=fake` DAN `PAYMENT_FAKE_ENABLED=true` DAN rahasia terisi, selain itu 503 (`fake_disabled`); event hanya dicatat bila tanda tangan terverifikasi | Sesuai | `FakeGateway.php:93-108`; `PaymentGatewayManager::gateway()`; controller meneruskan `getContent()`; verifikasi di `PaymentWebhookService.php:72`, penulisan DB pertama sesudahnya di `:104` |
| 2 | T-1: inquiry gagal atau bukan `paid` = 503 tanpa catat event; `paid` dengan nominal beda = satu-satunya penolakan permanen (`rejected_inquiry_mismatch`, 422); uang masuk selalu dapat diaktifkan lewat kiriman ulang (K-3) | Sesuai | `PaymentWebhookService.php:174-202` (503 di `:181`, `:187`, `:193`; penolakan permanen di `:196`) |
| 3a | T-3: pesanan `pending` tanpa `payment_url` dipulihkan pada POST berikutnya; `createTransaction` idempoten per `gatewayOrderId`; N-1 (review DOC-003): webhook untuk pesanan `pending` tanpa `payment_url` tetap diproses; penolakan permanen oleh penyedia = pesanan `failed` + 422, kegagalan sementara = tetap `pending` + 502 (pada `FakeGateway`, dua jalur) | Sesuai (PAY-002, `6ab900d`) | `PremiumOrderService.php:72`, `:130-169`; `FakeGateway.php:66`, `:82-86`; pencarian pesanan webhook tanpa syarat URL di `PaymentWebhookService.php:98-101`; test `pesanan_pending_tanpa_payment_url_tetap_diproses_N1`, `create_transaction_idempoten_per_gateway_order_id`, `create_transaction_klasifikasi_kegagalan_permanen_dan_sementara` |
| 3b | Batas minimum nominal saat transaksi dibuat (`min_amount_idr`, "C-7 / N-2" pada `c3b0aa9`), refaktor `rejectPermanently`, dan test balapan serta pembaruan `payment_url` ("N-1" pada `c3b0aa9`) | PAY-001 (`c3b0aa9`): Sesuai. PAY-002 (`6ab900d`): **tidak tersedia, tidak dinilai** | `c3b0aa9:PremiumOrderService.php:135`, `c3b0aa9:config/payment.php:20`. Pada `6ab900d`, `git grep min_amount` di `app` dan `config` tidak menemukan apa pun; yang ada di PAY-002 hanya validasi `price_idr` min:1 saat paket dibuat (`CreatePremiumPlanRequest.php:24`). `PremiumOrderRaceAndMinimumTest` hanya ada di `c3b0aa9`; test itu hanya ikut terhitung pada pohon gabungan virtual (sandbox), bukan pada PAY-002 |
| 3c | Klasifikasi respons penyedia: 401, 403, dan 429 = kegagalan sementara (502, pesanan tetap `pending`); 4xx validasi atas transaksi itu = penolakan permanen | **Belum diverifikasi terhadap adapter penyedia nyata** | Adapter penyedia nyata belum tersedia. Klasifikasi ini **wajib diuji saat FEAT-PAY-004**. Yang ada dan sudah diperiksa hanya dua jalur (permanen dan sementara) pada `FakeGateway` (lihat 3a) |
| 4 | C-1, C-2, C-4, C-5, C-6, C-8, C-9 (C-7 dinilai terpisah di butir 3b) | Sesuai | Nominal hanya untuk `paid` (`:120`); `paid` sudah = `ignored` tanpa inquiry (`:113-118`); status asing ke `pending` dan nominal pecahan ditolak (`FakeGateway.php:124-138`); body > 64 KB = 400 `bad_request` (`:49-59`); throttle per `ip:`; UPDATE bersyarat (`applyTerminal :150`, aktivasi `:57-70`); kunci pesanan lalu siswa (`PremiumActivationService.php:45`, `:51`); test `aktivasi_mengunci_pesanan_lalu_siswa...` |
| 5 | Aktivasi: dari akhir masa lama bila masih aktif, detik penuh, aktor audit = siswa pembayar, idempoten | Sesuai | `PremiumActivationService.php:53-55`, `:94`; test `perpanjangan_dari_akhir_masa_lama...` dan `webhook_yang_sama_dua_kali...` |
| 6 | Tanpa payload mentah, tanda tangan, rahasia gateway, atau `qr_payload` di log; tanpa dependensi composer baru; throttle webhook bukan bucket `anon` | Sesuai | Seluruh `Log::` di kode payment hanya memuat kode gateway dan `order_id`; `composer.json` dan `composer.lock` tidak berubah; limiter `'ip:' . $request->ip()` |
| 7 | Daftar 14 butir internal di log PAY-002 | Sesuai untuk butir 1 sampai 13; butir 14 jujur ditulis "belum terbukti" | Dicocokkan satu per satu dengan kode |
| 8 | Jumlah test | Lihat bagian "Hasil pengujian" | Tiga hasil dipisahkan di bagian itu; tidak diulang di sini |
| 9 | Matrix #78 sampai #82 | Sesuai | #78 `role:student,super_admin`; #79 hanya Super Admin, tanpa DELETE; #80 hanya Student, field selain `plan_id` ditolak 422, throttle 10 per menit per akun lewat middleware khusus setelah `jwt` dan `role`; #81 pesanan siswa lain 404 dan Student tidak melihat `gateway_*`; #82 publik tanpa JWT |

## Tindak lanjut (bukan pemblokir untuk pemeriksaan ini)

| # | Hal | Menunggu | Catatan |
|---|---|---|---|
| 1 | Klasifikasi 401, 403, dan 429 dari penyedia = kegagalan sementara (502, pesanan tetap `pending`) | FEAT-PAY-004 | `FakeGateway` hanya punya dua jalur (permanen dan sementara). Test kontrak adapter wajib mencakup ketiga respons tersebut saat adapter nyata ditulis. |
| 2 | Syarat untuk adapter nyata | FEAT-PAY-004 | Timeout 3 detik (`gateway_timeout_seconds` ada di config tetapi `FakeGateway` tidak memakainya); `hash_equals` atas body mentah; inquiry `paid` wajib membawa nominal (tanpa nominal sudah diperlakukan sebagai gagal). `PAYMENT_MIN_AMOUNT_IDR` (hanya ada di `c3b0aa9`/PAY-001, belum di PAY-002) masih bernilai awal 1; isi dengan batas penyedia yang sudah diverifikasi. |
| 3 | Throttle webhook per IP bergantung `TRUSTED_PROXIES` di Vercel (butir 14 log PAY-002) | Preview (FEAT-TEST-001 L3) | Belum terbukti. |
| 4 | Dua webhook serentak sungguhan | Preview (FEAT-TEST-001 L2) | Baru terbukti urutan kunci (`DB::listen`) dan simulasi bentrok kunci unik. |
| 5 | Cache `FakeGateway` konsisten antar-request di Preview (cache `database`) | Preview (FEAT-TEST-001 L4) | Belum diuji di Preview. |
| 6 | Merge aktual `feat/pay-002` dengan `c3b0aa9`, lalu suite penuh di komputer lokal | Pengembang | Prediksi bersih; hasil sah hanya dari komputer pengembang. |
| 7 | Hal yang hanya informasi | Pemantauan | Tiap tanda tangan salah menulis satu `Log::warning` (dibatasi 120 per menit per IP); `GET /premium/orders` oleh Super Admin menjalankan satu UPDATE `expired` pada seluruh tabel (sesuai Contract bagian 6; pantau bila tabel membesar); pesanan `expired` dan `failed` tidak diperiksa ulang saat baca (C-3b, sudah diterima). |

## Batas pemeriksaan

- `PremiumPlanService` dan `UpdatePremiumPlanRequest` **belum diperiksa baris demi baris**; perilakunya hanya dicakup `PremiumPlanTest` (lulus di sandbox).
- **Belum ada adapter penyedia nyata** (FEAT-PAY-004), jadi tidak ada yang diuji terhadap Midtrans.
- Pemeriksa bukan pihak independen dari pengembang (peran tunggal). Catatan ini adalah pemeriksaan pembanding, **bukan persetujuan independen**.

---

# FEAT-REVIEW-001 sebagian — Pemeriksaan pembanding ADMIN-001 dan ADMIN-002b

**Tanggal:** 15 Des 2026 · **Pemeriksa:** Claude (akun BE-3), atas permintaan pengembang backend (satu orang, sekaligus pemilik proyek) · **Sifat:** pembacaan kode ditambah test pembanding di sandbox. **Pemeriksaan pembanding, bukan review independen dan bukan validasi lokal.** Bagian PAY di atas tidak diubah.

## Ruang lingkup

Hanya (a) ADMIN-001 dan (b) ADMIN-002b. ADMIN-004 diperiksa akun lain. PAY-001, PAY-002, PREM-002, dan ADMIN-003 tidak diulang (ADMIN-003 hanya dibaca untuk butir paritas `qr_pending_count`). Catatan ini tidak menyatakan seluruh FEAT-REVIEW-001 selesai.

## Dasar pemeriksaan

| Butir | Cabang | Commit diperiksa | Keterangan |
|---|---|---|---|
| ADMIN-001 | `deploy/feat-admin-001` | `a877add` (kode opsi C: `e565b6b`) | Basis `deploy/feat-qr-001`. `a877add` hanya menambah log. |
| ADMIN-002b | `deploy/feat-admin-002` | `7fd0fd8` (kode: `d5c4390`) | Basis `deploy/vercel-pilot` e98fc26. |
| Pembanding paritas | `deploy/feat-admin-003` | `0c97bd2` (kode: `410da9b`) | Hanya dibaca. |
| SoT | Matrix v5.4 DRAF_2 rev14Des (baris #70, #84, #26 s/d #31, Business Rules 7, 29, 36); addendum FEAT-ADMIN-001 dan FEAT-ADMIN-002; HANDOFF v3 (1) | | |

## Hasil pengujian (hanya pembanding)

| Hasil | Angka | Batas |
|---|---|---|
| Sandbox, `a877add`: `SuperAdminQrTest`, `QrCardsTest`, `StudentListQrRegeneratedAtTest` | 45 passed (302 assertions) | Hanya tiga berkas ini. |
| Sandbox, `7fd0fd8`: `StudentImportAllOrNothingTest`, `SuperAdminStudentCreateImportTest`, `StudentImportTest`, `StudentNisnStaffCollisionTest` | 45 passed (381 assertions) | Hanya empat berkas ini. |
| Sandbox, `7fd0fd8`: `StudentImportRealTransactionTest` (termasuk dua proses PHP bersaing) dan `StudentImportPerfProbeTest` | 5 passed (41 assertions), 2 skipped | Probe dilewati bawaan (`RUN_PERF` tidak diset): **tidak ada angka waktu**. |
| Suite penuh | **Tidak dijalankan** di sandbox untuk kedua cabang | Angka lokal pengembang (708 dan 728 passed) dikutip dari log cabang masing-masing; tidak diverifikasi di sini. |
| Gabungan ADMIN-001 + ADMIN-003 (atau cabang lain) | **Tidak dijalankan** | Paritas pada butir A3 hanya dari pembacaan kode. |

Lingkungan sandbox: PHP 8.3.6, PostgreSQL 16, `composer install` dari `composer.lock` tiap cabang.

## Tabel review (Sesuai / Tidak sesuai / Tidak diperiksa)

### A. ADMIN-001 (`a877add`, kode opsi C `e565b6b`)

| # | Butir | Hasil | Bukti |
|---|---|---|---|
| A1 | Kartu sekelas Super Admin hanya untuk assignment `active` pada tahun ajaran `is_active` di sekolah rombel itu; rombel tahun lama atau sekolah tanpa tahun aktif = 200, `cards: []`, `total` 0, tanpa token berubah dan tanpa audit | Sesuai | `QrCardService.php:53-67` (subkueri `AcademicYear` per `school_id` rombel, `whereIn('academic_year_id', ...)` pada baris assignment yang sama dengan `rombel_id` dan `status`); test `super_admin_rombel_tahun_ajaran_lama_...`, `..._assignment_aktif_di_tahun_lama_dan_baru_...`, `..._sekolah_tanpa_tahun_ajaran_aktif_...` (lulus di sandbox) |
| A2 | Regenerate Super Admin hanya siswa `active`; `inactive`/`graduated` = 403 `forbidden`; siswa tidak ada = 404; tanpa perubahan data pada penolakan | Sesuai | `QrTokenService.php:44-55`; Matrix #84 dan Business Rules 29, 36; test `super_admin_regenerate_siswa_inactive_graduated_403_...` |
| A3 | Paritas dengan `qr_pending_count` (ADMIN-003) | Sesuai (pembacaan kode) | Kriteria sama: `students.status = active`, `regenerated_at` NULL atau tanpa baris `qr_tokens`, assignment `active` pada tahun ajaran `is_active` sekolah itu. `PremiumService.php` (cabang 0c97bd2) memakai `LEFT JOIN academic_years ... ay.is_active` dan `ay.id IS NOT NULL`; `QrCardService.php:53-67` memakai kriteria setara. Selisih kecil: ADMIN-003 menyamakan tahun dengan `sca.school_id`, ADMIN-001 dengan `rombel.school_id`; identik selama denormalisasi `sca.school_id = rombels.school_id` terjaga (ditegakkan aplikasi, DB Design 5.9; tidak ada CHECK DB). **Tidak ada test yang membandingkan keduanya pada data yang sama**, dan kedua cabang tidak digabung saat diperiksa |
| A4 | Aturan Teacher tidak berubah: rombel sekolah lain atau tidak ada = 404 (pesan sama); rombel lain di sekolah yang sama = 403; profil Teacher inactive = 403 | Sesuai | Cabang Teacher `resolveRombel()` tidak ada di diff `feat-qr-001` → `a877add` (hanya cabang Super Admin ditambah di atasnya); pesan 404 identik di `QrCardService.php:141` dan `:156`; cocok dengan Matrix #70. Test `teacher_tidak_berubah_...` hanya menegaskan status (403/404/404), bukan kesamaan pesan |
| A5 | Efek filter tahun aktif pada jalur Teacher | Sesuai | Rombel Teacher selalu dari tahun aktif (`TeacherScopeService::activeAssignment()` mensyaratkan `academicYear.is_active`), jadi filter baru tidak mengubah hasil Teacher selama `student_class_assignments.academic_year_id` = `rombels.academic_year_id` (dijaga `rombel_mismatch`, Contract bagian 9B). Test Teacher lama lulus |
| A6 | Tidak ada kebocoran lintas sekolah | Sesuai | Super Admin global menurut DS-03 dan Matrix #70/#84; Headmaster dan Student 403 oleh `role:teacher,super_admin` (`routes/v1/qr-token.php:12,19`), test `headmaster_dan_student_403_...` (kedua endpoint, tanpa perubahan data dan tanpa audit); Teacher tidak bisa ke sekolah lain (A4); respons kartu memuat data sekolah rombel itu saja (`QrCardService.php:105-116`) |
| A7 | Throttle 5/menit per akun, urutan `jwt` → `role` → throttle khusus, akun lain tidak terpengaruh | Sesuai | `routes/v1/qr-token.php:19`; test `throttle_super_admin_tetap_lima_per_menit_per_akun` |
| A8 | Audit `qr_regenerate` per siswa setelah commit, aktor = pemanggil | Sesuai | `QrCardService.php:100-103`; test `super_admin_qr_payload_lolos_login_qr_dan_audit_beraktor_super_admin` |
| A9 | Teks SoT lama "404 identik untuk rombel lain di sekolah yang sama" (DS 2.1 / AC Board) | Tidak diperiksa (teks DS dan Board tidak dibuka); Matrix #70 sudah memuat pemetaan 403/404 yang sama dengan kode | Addendum ADMIN-001 bagian 3 butir 2 meminta teks itu diluruskan |

### B. ADMIN-002b (`7fd0fd8`, kode `d5c4390`)

| # | Butir | Hasil | Bukti |
|---|---|---|---|
| B1 | Preview read-only (tidak ada User, Student, QR, assignment, audit; tanpa hash password) | Sesuai | `StudentImportService::preview()` dan `businessFailures()` (`:128-217`) hanya membaca; test `preview_tidak_menjalankan_perintah_tulis_ke_database` (`DB::listen` tanpa INSERT/UPDATE/DELETE/TRUNCATE) lulus di sandbox |
| B2 | Preview menjalankan aturan commit dan kode galat sama | Sesuai | `enrollmentViolation()` satu sumber (`StudentService.php`, dipakai `store()` dan preview); galat melewati `normalizeErrors()` yang sama (`:144`, `:286`); test `preview_menghasilkan_kesalahan_yang_sama_persis_dengan_commit_teacher_dan_super_admin` lulus. Batas: kegagalan teknis (`unexpected_error`, balapan) tidak mungkin terdeteksi preview; `Student::first()` tanpa urutan di `store()` vs id terkecil di preview hanya berbeda pada NISN ganda lintas sekolah (diakui addendum 6.7) |
| B3 | NISN kembar dalam file = `duplicate_assignment` pada baris kedua; baris pertama gagal → baris kedua dinilai ulang | Sesuai | `:180-203`; test `nisn_kembar_dalam_file_...` dan `nisn_kembar_yang_baris_pertamanya_gagal_...` |
| B4 | K1 pada `POST /students`, preview, commit: Teacher bukan rombelnya/tahun tidak aktif = 403; Super Admin rombel tidak ada atau tahun tidak aktif = 422; Headmaster dan Student 403 | Sesuai | `StudentService::createScope()` (`:177-206`) dipanggil `store()`, `assertOwnActiveRombel()` (preview dan commit); Matrix #29 (teks K1); test `k1_*` (3 jalur) lulus. Catatan: untuk Teacher, `rombel_id` yang **tidak ada** = 422 lewat `exists:rombels,id` pada request (`StudentImportPreviewRequest.php:20`, `CreateStudentRequest`, `StudentImportCommitRequest`), sedangkan yang ada tetapi bukan miliknya = 403; ini keputusan N-1 yang sudah final (Contract bagian 9D), bukan temuan |
| B5 | All-or-nothing dan rollback (Teacher dan Super Admin) | Sesuai | `commit()` `:228-288` (satu transaksi luar, savepoint per baris dari `store()`); test `StudentImportRealTransactionTest` (5, termasuk kegagalan di `TransactionCommitting` dan dua proses bersaing) lulus di sandbox. Belum terbukti di Preview/Supabase dan di Windows (sesuai log cabang) |
| B6 | Jumlah query preview tidak tumbuh per baris | Sesuai | Tiga kueri massal (`:167-178`); test `jumlah_query_preview_tidak_tumbuh_per_baris` membandingkan 4 vs 60 baris (sama). Test tidak mengunci angka absolut |
| B7 | Audit `student_create`: hanya Super Admin, setelah commit batch, non-blocking | Sesuai (kode), **tanpa test khusus untuk non-blocking** | Import: `:265-274` (hanya bila `$failed === []` dan role `super_admin`); `POST /students`: `StudentService::store()` `:128-131`; Teacher tidak diaudit; `AuditLogService::record()` menelan exception. Test: audit Super Admin ditulis sesudah commit (`RealTransaction ...:154`), Teacher tanpa audit, ditolak = nol audit. Tidak ada test yang membuat penulisan audit gagal lalu memastikan import tetap sukses |
| B8 | Status batch hanya milik sendiri; selain itu 404 | Sesuai | `StudentImportController::status()` `:97-103` (`created_by` = user login, `type = student`); test: Super Admin membaca batch sendiri (juga yang `rejected`), Teacher membaca batch Super Admin = 404, Headmaster 403. Arah sebaliknya (Super Admin membaca batch Teacher) tidak diuji; kode simetris |
| B9 | `ImportService` hanya ditambah; import guru tidak berubah | Sesuai | `git diff e98fc26 7fd0fd8 -- ImportService.php`: 24 baris tambah, 0 hapus (`validate()` publik, `summarize()`) |
| B10 | Test lama yang diubah pada 002b hanya menambah `rombel_id` pada preview | Sesuai | `git diff 9298798 7fd0fd8` pada `StudentImportTest` dan `SuperAdminStudentCreateImportTest`: hanya penambahan `rombel_id`. (Dua perubahan test tahap pertama, `headmaster_tidak_bisa_akses_...` dan `StudentNisnStaffCollisionTest`, di luar 002b dan sudah tercatat di addendum bagian 4) |
| B11 | Probe performa dilewati bawaan dan tanpa angka | Sesuai | 2 skipped di sandbox; log dan addendum 6.6 menulis BELUM TERUKUR |
| B12 | Test lokal hijau (728 passed, 2 skipped) | Tidak diperiksa | Angka dari log pengembang; di sandbox hanya berkas tersebut di atas yang dijalankan |

## Temuan dan dampak

Tidak ada temuan pemblokir. Semua di bawah bersifat catatan; tidak ada perubahan kode yang diminta oleh pemeriksaan ini.

| # | Temuan | Tingkat | Dampak | Keputusan |
|---|---|---|---|---|
| T-1 | **Kode 002b masih `MAX_ROWS = 200`** (`ImportService.php:49`; test `preview_menolak_file_lebih_dari_200_baris`). Matrix rev14Des dan handoff mencatat OPEN-02 diputuskan 14 Des 2026: batas **100** (Student dan guru) | Info (kesenjangan terhadap SoT terbaru) | Bukan cacat 002b: pekerjaannya dijadwalkan di FEAT-ADMIN-002c (`deploy/feat-admin-002c`), dan `7fd0fd8` ditulis sebelum keputusan itu. Risikonya hanya bila `7fd0fd8` ter-merge tanpa 002c | Merge 002c bersama 002b (sesuai urutan handoff) |
| T-2 | Regenerate satuan Super Admin hanya memeriksa `status = active`, **tanpa syarat assignment pada tahun ajaran aktif**; kartu sekelas dan `qr_pending_count` mensyaratkannya | Rendah | Sesuai keputusan 13 Des (Matrix #84: "hanya siswa active"), tetapi asimetris: siswa `active` yang hanya punya assignment di rombel tahun lama atau tanpa assignment dapat dibuatkan kartu satuan, tetapi tidak pernah dihitung pending | Tidak perlu diubah bila asimetri disengaja; **keputusan Anda** bila ingin simetri |
| T-3 | Regenerate satuan (Teacher dan Super Admin) tidak memakai `FOR UPDATE`; kartu sekelas mengunci baris siswa | Rendah (sudah ada sebelumnya; addendum ADMIN-001 menyebut cabang Teacher "tetap tanpa kunci baris") | Regenerate satuan yang bersamaan dengan kartu sekelas atau regenerate lain dapat saling menimpa token; payload yang kalah menjadi tidak berlaku. Pemulihan: regenerate ulang | Diterima bila ingin; tidak diuji |
| T-4 | Preview memvalidasi seluruh file lebih dulu, baru memeriksa batas baris (`StudentImportService.php:133-138`); commit menghitung baris dulu (`StudentImportController.php:46-51`) | Rendah | File sampai 4 MB diproses penuh sebelum ditolak 422; tidak ada kebocoran data | Boleh diabaikan atau dirapikan di 002c |
| T-5 | Perubahan **breaking untuk FE**: `rombel_id` wajib pada preview; commit ditolak = HTTP 200 dengan `committed:false` | Info (sudah dicatat addendum 6.8) | FE import harus mengirim `rombel_id` dan menampilkan `errors[]` saat ditolak; belum ada bukti FE disesuaikan | Waktu pemberitahuan FE: keputusan Anda |
| T-6 | Beberapa jaminan hanya terbukti di sandbox/pembacaan kode: paritas ADMIN-001 vs `qr_pending_count` pada data yang sama; non-blocking audit `student_create` | Info | Lihat A3 dan B7 | Dapat ditambah sebagai test lintas fitur pada FEAT-INTEG-001 atau FEAT-TEST-001 |

## STATUS EKSEKUSI (jujur)

- **Hasil lokal pengguna untuk catatan ini: belum ada.** Semua angka test di atas berasal dari sandbox (PHP 8.3.6, PostgreSQL 16) dan hanya pembanding. Suite penuh tidak dijalankan di sandbox; gabungan cabang tidak dijalankan.
- Yang saya **baca**: seluruh kode yang dirujuk pada tabel; yang saya **jalankan**: hanya berkas test yang disebut di bagian "Hasil pengujian".
- Belum terbukti: probe performa import (tanpa angka), rollback di Preview/Supabase dan Windows, dua commit bersamaan di luar sandbox, paritas ADMIN-001/ADMIN-003 pada gabungan.
- Pemeriksa bukan pihak independen dari pengembang (peran tunggal). Ini pemeriksaan pembanding, **bukan persetujuan independen**.

## Tabel review silang (diisi pemeriksa)

| Pemeriksa | Tanggal | Butir yang diperiksa | Hasil | Catatan |
|---|---|---|---|---|
|  |  |  |  |  |
