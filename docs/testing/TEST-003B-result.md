# TEST-003B: hasil resmi (FEAT-TEST-001B, bagian H sampai L)

**Status: run 2 bersih (0 gagal).** Dijalankan Pemilik di komputer lokal dengan Newman terhadap BE uji; laporan ini ditulis dari angka yang dilaporkan Pemilik, bukan dari berkas JSON (arsip lokal Pemilik, tidak di-commit). Tidak ada token, password, atau `PAYMENT_FAKE_WEBHOOK_SECRET` di dokumen ini. Koleksi: `TEST-003B.postman_collection.json` @ `4cbee60` (330 request). README: `TEST-003B-README.md`.

## Ringkasan

| | Run 1 | Run 2 |
|---|---|---|
| Tanggal | 18-19 Des 2026 (waktu tepat tidak tercatat) | 18-19 Des 2026 (setelah run 1) |
| BE uji | `https://anaktumbuh-fag77dlpv-nisrina1.vercel.app`, kode `78b1519` | sama |
| Gateway pembayaran | `fake` (`PAYMENT_FAKE_ENABLED=true`) | sama |
| Berkas import (`--run` / `file_run`) | `161226` (berkas bawaan) | `181226` (dibuat ulang) |
| Request | 330 dijalankan, 0 gagal | 330 dijalankan, 0 gagal |
| Asersi | 390 dijalankan, **26 gagal (semua folder I)** | 390 dijalankan, **0 gagal** |
| Durasi | 4 menit 32,7 detik | 4 menit 30,6 detik (rata-rata 184 ms per request) |

## Run 1: 26 kegagalan di folder I, satu akar

- Bukti pada JSON run 1: `I1p` (Teacher, 3 baris valid) dijawab 200 dengan `assignment_conflict` untuk NISN `71612261001` sampai `71612261003`; `I6b` dijawab 409 `assignment_conflict`; `I14a` (Headmaster, import guru) `batch_id` 36, `successful_rows` 0, `rejected_rows` 4 (baris 2, 4, 5: NIP sudah terpakai; baris 3: gender tidak valid).
- Kegagalan lain (`I1c`, `I1v`, `I11`, `I2*`, `I6a`, `I16*`, dan padanan Super Admin) adalah akibat beruntun dari penolakan pertama, bukan masalah terpisah.
- **Penyebab (dugaan kuat, tidak terbukti langsung):** berkas `--run 161226` sudah pernah lolos commit pada putaran sebelumnya, dan data import bersifat permanen (README memperingatkan hal ini). Putaran itu membuat rombel baru tiap run, jadi NISN lama berada di rombel lain pada tahun ajaran yang sama (`assignment_conflict`). Kueri SQL verifikasi (`students` dengan NISN berawalan `7161226`) dijalankan tetapi hasilnya tidak terekam. Pendukung tidak langsung: run 2 dengan berkas baru (`181226`; kueri `7181226%` menghasilkan 0 sebelum dipakai) bersih sepenuhnya.
- Karena import bersifat all-or-nothing, penolakan pada run 1 tidak menambah data import.

## Run 2: bersih

Seluruh 390 asersi lulus pada folder H, I, J, K, dan L, termasuk import all-or-nothing untuk Teacher dan Super Admin (rollback, kesalahan dilaporkan seluruhnya, batas 100 baris) dan kasus pembayaran FakeGateway (L1, L3 dan sekitarnya).

## Yang belum terbukti atau tidak tercakup

- **Alur bayar sukses (L2: `premium_until` bertambah sekali setelah `paid`) tidak dapat diuji dengan FakeGateway di Preview** (GAP-L-1, REVIEW-002 T-4). Dibuktikan hanya oleh FEAT-PAY-003 dengan Midtrans sandbox.
- Waktu respons import 100 baris dan rollback di Supabase tidak tercatat di laporan ini (ada di JSON arsip lokal). Angka itu belum dicatat dan belum menjawab OPEN-02.
- Kegagalan di tengah transaksi dan dua permintaan serentak tidak dapat diuji lewat API (ditandai di koleksi); sebagian ditutup test PHPUnit.
- Hasil hanya berlaku untuk `PAYMENT_GATEWAY=fake` dan kode `78b1519`. Kasus L tidak dapat dijalankan lagi setelah gateway diganti ke Midtrans.

## Data yang tertinggal di BE uji

- Berkas `181226` yang lolos commit menjadi data permanen (siswa, assignment, guru). Putaran berikutnya wajib memakai nomor `--run` baru dan `file_run` yang sama.
- Kasus L1 membuat pesanan premium `pending` baru untuk siswa `9999000002` (kedaluwarsa 24 jam). Pesanan lama id=3 (16 Des) masih berstatus `pending` di DB walau `expires_at` terlewati (BE menandai kedaluwarsa secara malas) dan tidak mengganggu kasus L.
