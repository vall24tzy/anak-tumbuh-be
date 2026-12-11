# FEAT-ADMIN-001 — Log

**Status:** SELESAI (hasil lokal 10 Des 2026); kode, test, dan dokumen selesai ditulis dan terverifikasi di lokal. **PIC:** Orang 1 (juga Pemilik) · **Tanggal:** 10 Des 2026 · **Cabang:** `deploy/feat-admin-001` dari `deploy/feat-qr-001` (df5a452). **Dependensi:** SoT-Amendment-FEAT-ADMIN-DS01-DS08 (ditandatangani 10 Des 2026, di cabang `docs/feat-admin`) dan FEAT-QR-001 (DONE). Catatan: Task Board v2.0 baris 20 masih menulis "dokumen DS belum ditandatangani"; saya ikuti dokumen yang bertanda.

## Dikerjakan

Super Admin (global) pada `qr-cards` dan `regenerate`, dan `qr_regenerated_at` di list. Detail dan keputusan pemilik di `docs/addendum/FEAT-ADMIN-001.md`. Berkas kode: `routes/v1/qr-token.php`, `QrCardService`, `QrTokenService`, `StudentListResource`, `StudentService` (satu baris), dua komentar controller/resource. Test: `SuperAdminQrTest` (baru, 12), dua test lama disesuaikan.

## STATUS EKSEKUSI

**Hasil lokal pemilik (PHP 8.3.30)** menjadi acuan sah; hasil sandbox sebelumnya (PHP 8.3.6, PostgreSQL 16) dicatat sebagai pembanding.

- `SuperAdminQrTest` (lokal): **12 passed (88 assertions)**, durasi `41.80s`.
- Suite penuh `php artisan test` (lokal): **752 passed, 0 gagal (4788 assertions)**, durasi `260.54s`.
- Pembanding sandbox sebelumnya: gabungan test QR terkait 51 passed (302 assertions); suite penuh 744 passed, 8 gagal (4773 assertions) pada `Deploy\TrustedProxies*Test` dan `Security\EnforceHttpsTest` (lingkungan sandbox)—kini terbukti hijau di lokal.
- Uji mutasi (sandbox): tanpa perubahan kode (route dan app dicabut), 8 dari 12 test baru gagal; 4 sisanya test negatif/tak berubah (Headmaster dan Student 403, Teacher tidak berubah, hanya dua route).
- BELUM terbukti: waktu respons rombel besar di Supabase, limiter dengan cache `database` di Preview (FEAT-TEST-001); bukti E4 (limiter global dan TRUSTED_PROXIES) tetap menunggu.

## Gap yang dicatat

1. Dua asersi lama diubah (hak Super Admin dibalik DS-03 dan DS-07).
2. DS 2.1 dan AC board menulis "rombel lain 404 identik" untuk Teacher; kode dan QR-001 menetapkan 403 untuk rombel lain di sekolah yang sama. Teks DS dan board perlu diluruskan; tidak diubah di sini.
3. Aturan regenerate satuan Super Admin hanya siswa `active` tidak ada di DS (keputusan pemilik).
4. Matrix #84 sudah memuat baris regenerate satuan; nomor dan isi tidak saya ubah.

## Tabel review (pemeriksaan pembanding oleh Claude; bukan review independen)

| #   | Pemeriksaan                                                                       | Hasil                       |
| --- | --------------------------------------------------------------------------------- | --------------------------- |
| 1   | Cakupan hanya QR; tanpa endpoint, migration, atau dependensi baru                 |                             |
| 2   | Teacher tidak berubah (403 rombel lain sekolah sama, 404 sekolah lain/tidak ada)  |                             |
| 3   | Headmaster dan Student 403 pada kedua endpoint                                    |                             |
| 4   | Respons, throttle, no-store, kunci FOR UPDATE, audit setelah commit tidak berubah |                             |
| 5   | Aktor audit Super Admin                                                           |                             |
| 6   | `qr_regenerated_at` hanya di list untuk Super Admin, tanpa N+1                    |                             |
| 7   | Dua asersi lama yang diubah hanya sebatas mengeluarkan Super Admin                |                             |
| 8   | Test lokal hijau                                                                  | Lulus (752 passed, 0 gagal) |
