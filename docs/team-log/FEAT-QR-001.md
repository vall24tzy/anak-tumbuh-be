# FEAT-QR-001 — Log

**Status:** kode, test, dan dokumen selesai ditulis; menunggu review silang Orang 2. **PIC:** Orang 1 · **Tanggal:** 3 Des 2026 · **Cabang:** `deploy/feat-qr-001`, dibuat dari `deploy/feat-school-001` (54e1637). Belum DONE sampai direview dan di-merge sesudah FEAT-SCHOOL-001.

## Dikerjakan
Endpoint kartu QR sekelas: guru menekan satu tombol, backend menerbitkan token QR untuk semua siswa aktif di rombelnya yang belum pernah punya QR, lalu mengirim data kartunya (nama siswa, kelas, sekolah dengan kecamatan dan kabupaten, dan `qr_payload`); frontend yang menggambar QR dan mencetak. Inti penerbitan token dipisah dari `QrTokenService::regenerate()` menjadi `issueToken()` agar dipakai bersama tanpa menyalin penandatanganan payload, dan kontrak `regenerate()` tidak berubah. Seluruh penerbitan satu transaksi, audit `qr_regenerate` ditulis setelah commit, dan ada limiter khusus 5 per menit per akun. Baris siswa roster juga dikunci (`FOR UPDATE`, urut id) sebelum kelayakan dibaca ulang; ini keputusan di luar spesifikasi (lihat bagian "Keputusan di luar spesifikasi").

Berkas: `QrTokenService` (ekstraksi `issueToken()`); baru `QrCardService`, `QrCardController`, `ThrottleQrCards`; `routes/v1/qr-token.php`; `AppServiceProvider` (limiter `qr-cards`); `bootstrap/app.php` (alias `throttle.qr-cards`); test baru `tests/Feature/Student/QrCardsTest.php` (21 test); `docs/addendum/FEAT-QR-001.md`.

## Diperiksa
Test baru: role dan scope (401, 403, 404 identik, 403 bukan rombel aktif, Teacher inactive pada semua rombel); kelayakan siswa (aktif, belum pernah punya QR, tanpa baris `qr_tokens`, inactive, graduated, rombel lain, yang sudah punya QR tidak berubah); atomik (kegagalan pada siswa ke-2 menggulung semuanya, nol audit); audit satu baris per siswa dan terbukti ditulis di luar transaksi; login QR end-to-end untuk semua payload, token lama tidak berlaku lagi; panggilan kedua kosong dan payload pertama tetap valid; `no-store`; `qr_payload` tidak ada di log; limiter (ke-6 429, 401 dan 403 tidak memakai kuota, akun lain tidak terpengaruh, permintaan yang lolos `jwt` dan `role` memakai kuota walau 404); parameter tak dikenal diabaikan; routing tidak bentrok.

## STATUS EKSEKUSI
Lokal Orang 1 (PHP 8.3, `.env` ada, `DB_HOST=127.0.0.1`), 4 Des 2026: suite penuh **739 passed (4698 assertions)**, 0 gagal, 513,60 dtk. Cocok dengan perkiraan 718 (basis `deploy/feat-school-001`) + 21 test baru.

Sebelumnya, di sandbox (bukan komputer Orang 1):
- Test baru: 21 passed (143 assertions). `QrTokenTest` yang sudah ada: 8 passed.
- Uji mutasi: test gagal pada 8 kesalahan yang sengaja dibuat (throttle sebelum `jwt`/`role`, audit di dalam transaksi, tanpa transaksi, mengabaikan `regenerated_at`, `Log::info` memuat payload, tanpa `no-store`, siswa inactive ikut, tidak memeriksa rombel aktif Teacher).
- Suite penuh: 731 passed, 8 gagal; basis (`feat-school-001`) 710 passed dengan 8 gagal yang sama (selisih tepat 21). Kedelapan itu ada di `Deploy\TrustedProxies*Test` dan `Security\EnforceHttpsTest`, gagal juga pada kode asli di sandbox, hijau di lokal Orang 1 pada baseline sebelumnya. Hasil lokal sudah ada di atas.
- Waktu respons di database lokal sandbox: 40 siswa 0,13 dtk, 200 siswa 0,63 dtk.

## Keputusan di luar spesifikasi: penguncian baris (`FOR UPDATE`)
**Status: keputusan teknis Orang 1, perlu konfirmasi Pemilik.** Addendum QR/School bagian 1 dan DF-05 tidak menyebut penguncian; yang tertulis hanya satu transaksi dan atomik. Penguncian ditambahkan di `QrCardService::issueForRombel()` untuk menutup satu celah: dua permintaan hampir bersamaan pada rombel yang sama (mis. klik ganda lewat dua tab, atau dua guru) bisa sama-sama menerbitkan token untuk siswa yang sama dan saling membatalkan token yang baru dibuat.

Cara kerjanya, dan syarat yang dijaga (dari review Orang 2):
1. Id siswa roster diambil (aktif, assignment aktif di rombel itu).
2. Baris `students` untuk id itu dikunci dengan `FOR UPDATE`, **urut id**. Urutan tetap membuat dua permintaan tidak saling menunggu dalam lingkaran (tidak ada deadlock antar permintaan).
3. SESUDAH kunci didapat, siswa dan `qrToken`-nya dibaca ULANG (`with(['user','qrToken'])` dieksekusi setelah kunci). Kelayakan ("belum pernah punya QR") dihitung dari pembacaan ulang ini, bukan dari pembacaan sebelum kunci. Bila urutannya dibalik, kunci tidak mencegah apa pun. Permintaan kedua melihat `regenerated_at` sudah terisi dan melewati siswa itu.
4. Kunci dipegang sampai commit, jadi kartu hanya dikirim untuk token yang sudah commit.

Konsekuensi yang diterima:
- Selama transaksi (0,13 dtk untuk 40 siswa dan 0,63 dtk untuk 200 siswa di sandbox) baris siswa itu tidak bisa diubah proses lain (mis. `PATCH /students/{id}`, lifecycle). Waktu ke Supabase belum diukur (lihat bawah).
- `POST /qr-tokens/{student_id}/regenerate` (satuan) TIDAK mengambil kunci ini, jadi regenerate satuan yang tepat bersamaan dengan kartu sekelas pada siswa yang sama bisa saling menimpa (yang terakhir menang, token yang pertama tidak berlaku). Tidak ditutup di task ini.
- Belum ada test dengan dua koneksi paralel sungguhan; test saat ini hanya membuktikan logika dalam satu proses (lihat "Belum bisa dipastikan").
Bila Pemilik menolak penguncian: hapus baris `lockForUpdate()` di `QrCardService`; spesifikasi (satu transaksi, atomik) tetap terpenuhi.

## Belum bisa dipastikan
- Penguncian baris (dua permintaan hampir bersamaan) hanya diuji secara logika dalam satu proses; belum diuji dengan dua koneksi paralel sungguhan.
- Waktu respons ke Supabase (latensi jaringan per query) belum diukur; tiap siswa memakai sekitar dua query. Perlu diukur di Preview sebelum dipakai rombel besar.
- Test limiter memakai cache array; perilaku dengan cache production (Vercel, multi-instance) mengikuti konfigurasi cache di sana.

## Catatan basis dan urutan merge
Cabang dari `deploy/feat-school-001`; merge SESUDAH FEAT-SCHOOL-001. `deploy/vercel-pilot` masih di e98fc26 dan DEPLOY-SECURITY-002 belum di-merge, jadi test penjaga Concurrency tidak ada di basis ini. Bila review SCHOOL-001 menuntut perubahan, patch ini mungkin perlu rebase.

## Keterbatasan yang diterima (DF-04)
Tidak idempoten; panggilan kedua tidak mengembalikan kartu yang sudah dibuat. Pemulihan per siswa lewat `POST /qr-tokens/{student_id}/regenerate`.

## Review silang (Orang 2)
| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Hanya berkas task ini yang berubah (`git diff --stat`) | |
| 2 | `php artisan test` penuh hijau | |
| 3 | Throttle memakai middleware khusus, urutan `jwt`, `role`, lalu throttle | |
| 4 | Audit ditulis setelah commit; `AuditLogService` dan `audit_logs` tidak diubah | |
| 5 | Kontrak `regenerate()` tidak berubah (`QrTokenTest` hijau) | |
| 6 | Tidak ada `Log::` yang memuat payload atau respons | |
