# FEAT-TEST-001B: log

**Status:** koleksi, skrip, berkas import, dan README selesai ditulis; **hasil lokal Pemilik BELUM ada**. Belum DONE. **PIC:** BE-2 (akun paralel) · **Tanggal:** 16 Des 2026 · **Cabang:** `docs/feat-test-001b`, dibuat dari `docs/feat-test-001` (`882b7e9`).

## Dikerjakan

Koleksi Postman baru `docs/testing/TEST-003B.postman_collection.json` untuk bagian H (kartu QR Super Admin), I (import Student all-or-nothing untuk Teacher dan Super Admin, K1, batas 100 baris), J (daftar siswa Super Admin), K (daftar rombel Super Admin), L (pembayaran FakeGateway) dari `FEAT-TEST-001-draf-kasus-uji.md`. 210 request dalam 6 folder: 0 setup (17), H (28), I (74), J (48), K (9), L (34). Data uji khusus putaran dibuat lewat API di folder 0 (rombel, guru, siswa) supaya fixture bersama tidak berubah. Berkas import `.xlsx` dibuat oleh `docs/testing/gen_test003b_import_files.py` (17 berkas kecil dilampirkan, `--run 161226`). Alamat BE uji dan password = variabel koleksi (kosong di berkas). `TEST-003B-README.md`: cara menjalankan, urutan dan jeda, tabel hasil KOSONG, kasus yang tidak bisa lewat API. Tanpa perubahan kode aplikasi, koleksi lama, atau berkas draf.

## STATUS EKSEKUSI

- **Lokal Pemilik / BE uji (Preview, Supabase): BELUM dijalankan.** Tabel hasil di README kosong.
- **Sandbox (pembanding saja).** BE `deploy/feat-integ-001` (`510dba9`) dijalankan di sandbox (PHP 8.3.6 built-in server, PostgreSQL 16, `PAYMENT_GATEWAY=fake`, cache file, akun uji dari `scripts/buat-akun-uji.php`, `FORCE_HTTPS=false`), koleksi dijalankan dengan newman:
  - Putaran penuh, koleksi asli, satu pemanggilan: **210 request, 390 asersi, 0 gagal**, 3m26s (termasuk tiga jeda 61 detik). Dijalankan dua kali; putaran pertama menemukan 2 cacat test (di bawah), putaran kedua (setelah perbaikan) bersih.
  - Cacat pada test saya yang ditemukan dan diperbaiki lewat run ini: siswa "penyalip" test race masuk rombel yang dihitung (3 gagal); awalan NISN `q` terlalu lebar (1); nama test waktu salah kutip; L3 menghitung webhook sebelumnya (429 pada ke-110, kini menunggu jendela bersih, 429 pada ke-121); perbandingan angka vs string pada variabel koleksi (2).
  - **Uji mutasi pada BE sandbox:** `MAX_ROWS` diubah 100 -> 200: 14 asersi gagal (I17 Teacher, Super Admin, dan guru); kode dikembalikan.
  - Waktu import di sandbox (localhost, bukan Supabase/Vercel): commit 100 valid sekitar 0,8 sampai 1,7 detik; rollback sekitar 0,8 sampai 1,5 detik. **Tidak mewakili Preview**; angka OPEN-02 harus dari Preview.
- **Belum terbukti:** perilaku di Preview/Supabase (waktu import 100 baris, batas fungsi Vercel, `TRUSTED_PROXIES` untuk limiter IP, cache database untuk FakeGateway); apakah aplikasi Postman menunggu `setTimeout` untuk jeda (diuji hanya dengan newman); semua kasus di README bagian 6 (tidak bisa lewat API: I7, I8, audit SQL, J7, K3, K5 sebagian, K6 sebagian, L1/L2 serentak); berkas lampiran `161226` sendiri (sandbox memakai berkas dengan `--run` lain dari skrip yang sama, strukturnya identik).

## Temuan dan keputusan untuk Anda

1. **GAP-L-1 (utama).** Status penyedia `FakeGateway` hanya bisa diubah dari PHP (`setStatus`); tidak ada jalur HTTP. Webhook `paid` di Preview selalu 503 `payment_gateway_error`, `premium_until` tidak pernah bertambah, jadi draf L2 (dua webhook `paid`) dan alur "bayar sampai premium" tidak terbukti di Preview. Koleksi mencatat ini sebagai W6 (asersi 503) dan menguji semua jalur lain (tanda tangan, nominal, `pending`/`failed`/`expired`, duplikasi event, idempotensi pesanan). Pilihan: terima dan buktikan `paid` di FEAT-PAY-003 (Midtrans sandbox); atau tugas terpisah bila ingin jalur uji khusus. Tidak ada jalur baru yang saya tambahkan.
2. **Draf berbeda dari kode:** I9 "rombel tidak ada" untuk Teacher = 422 `validation_failed` (validasi `exists` sebelum cek scope), bukan 403. Koleksi mengikuti kode; draf tidak diubah.
3. **OPEN-02:** isi tabel waktu di README dari Preview lalu putuskan 100 atau turun.
4. Cakupan yang lebih sempit dari draf (README bagian 6): J3 hanya 5 kombinasi siswa x rombel (kombinasi premium sekolah akan mengubah fixture bersama), K5 tanpa siswa tahun lama.

## Tabel review (pemeriksaan pembanding; dikosongkan untuk pemeriksa)

| # | Butir | Hasil | Bukti |
|---|---|---|---|
|  |  |  |  |
