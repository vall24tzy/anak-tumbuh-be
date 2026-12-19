# TEST-003A: hasil resmi (FEAT-TEST-001A, bagian A sampai E)

**Status: run 2 selesai dengan 1 asersi gagal (D6.2), penyebabnya cacat asersi pada koleksi, bukan perilaku BE.** Dijalankan Pemilik di komputer lokal dengan Newman terhadap BE uji; laporan ini ditulis dari angka yang dilaporkan Pemilik, bukan dari berkas JSON (arsip lokal Pemilik, tidak di-commit). Tidak ada token atau password di dokumen ini. Koleksi: `TEST-003A.postman_collection.json` @ `2b6d65b` (235 request). README: `TEST-003A-README.md`.

## Ringkasan

| | Run 1 | Run 2 |
|---|---|---|
| Tanggal | 17 Des 2026 | 18-19 Des 2026 (waktu tepat tidak tercatat) |
| BE uji | kode `510dba9` (sebelum deploy ulang) | `https://anaktumbuh-fag77dlpv-nisrina1.vercel.app`, kode `78b1519` |
| Gateway pembayaran | `fake` | `fake` |
| Request | 234 | 235 dijalankan, 0 gagal |
| Asersi | 448 dijalankan | 453 dijalankan |
| Gagal | 8 (semua bagian D, satu akun) | **1 (D6.2)** |
| Dilewati | 5 asersi (tidak dapat diuji lewat API, sesuai desain) | tidak tercatat di JSON; desain koleksi tetap 5 |
| Durasi | tidak tercatat | 4 menit 50,5 detik |

## Run 1 (17 Des): 8 gagal, satu penyebab

Semua 8 kegagalan ada di bagian D pada satu akun, siswa `9999000001`, yang `premium_until`-nya `null` di BE uji padahal skrip akun uji memberinya premium perorangan. Audit (`audit_logs`, aksi `student_premium_update`, entitas siswa itu) mencatat tiga perubahan: id 50 dan 55 oleh `superadmin1` (16 Des, selang sekitar 26 detik, tampak seperti uji manual set lalu cabut) dan id 1058 oleh `uji_superadmin` (17 Des). Audit tidak memuat nilai, jadi pelaku pasti tidak terbukti. Koleksi sendiri tidak menyentuh `9999000001` (`st_sw1` pada koleksi adalah siswa yang dibuat koleksi). Pemulihan: `scripts/buat-akun-uji.php` dijalankan ulang (aman diulang); `premium_until` `9999000001` terisi `2027-12-18` pada pemeriksaan Pemilik.

## Run 2 (18-19 Des): 1 gagal

Satu-satunya kegagalan: **D6.2 "Teacher: ranking angkatan 200"**, asersi "siswa non-premium ikut tampil". Pesan Newman: `expected [ 'Aaa A 1797462729966', …(19) ] to include 'Siswa Tanpa Premium'`.

### Disposisi D6.2: cacat asersi (paginasi), bukan perilaku BE

- Daftar berisi tepat 20 elemen (1 tampil + 19), sama dengan `per_page` bawaan. Request D6.2 (`GET /rankings/angkatan`) tidak membawa `per_page` atau `page`, jadi asersi hanya melihat halaman pertama.
- Urutan ranking `poin DESC, name ASC`: siswa berpoin 0 berurut nama, dan data uji (siswa buatan putaran sebelumnya, mis. `Aaa A ...`) mengisi halaman pertama sebelum "Siswa Tanpa Premium".
- D6.1 (ranking rombel, daftar kecil) lulus dan menampilkan kedua siswa. Perilaku "Teacher melihat semua siswa" juga diuji di sisi BE (PREM-002).
- Pembuktian belum langsung: `meta.total` D6.2 tidak tercatat. Kesimpulan didasarkan pada panjang daftar dan urutan.
- **Koleksi belum diubah.** Usulan perbaikan (keputusan Pemilik): telusuri halaman sampai `meta.total_pages` (bukan hanya menaikkan `per_page`, karena data uji bertambah tiap putaran). Status D6.2 dibiarkan gagal sampai itu dikerjakan.

## Yang belum terbukti atau tidak tercakup

- Lima asersi "tidak dapat diuji lewat API" (A13, audit B1.3 dan B2.5, C4.1, C6) memerlukan kueri SQL manual. Status kueri itu tidak dilaporkan pada laporan ini; anggap belum dijalankan.
- Bagian F (regresi TEST-001 dan TEST-002 lama) dan G (cetak dan pindai, pemeriksaan manual) bukan bagian koleksi ini.
- Hasil ini hanya berlaku untuk `PAYMENT_GATEWAY=fake` dan kode `78b1519`.
- Hasil sandbox pada README adalah pembanding, bukan hasil resmi.

## Data yang tertinggal di BE uji

Koleksi membuat siswa, rombel, dan data uji lain tiap putaran (nama berstempel waktu). Data itu permanen dan menambah isi ranking angkatan (lihat D6.2).
