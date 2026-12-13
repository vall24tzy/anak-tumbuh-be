# Team log FEAT-PAY-002 — Webhook pembayaran dan aktivasi premium

Tanggal: 12 Des 2026 · Pelaksana: pengembang backend tunggal (juga Pemilik) · Pemeriksa pembanding: Claude (pembacaan statis; bukan eksekusi)
Cabang kerja: `feat/pay-002`, dari `feat/pay-001` (`17bb077`). Catatan implementasi: `docs/addendum/FEAT-PAY-002.md`.

## Status

**Kode selesai; test lokal lulus (lihat "Hasil lokal").** Sandbox tidak punya PHP; di sandbox hanya sintaks semua berkas PHP yang ditambah atau diubah yang diperiksa (parser PHP 8): 0 gagal. Hasil test yang sah hanya dari komputer lokal (PHP 8.3.30).

Hasil lokal: lihat bagian "Hasil lokal" di bawah.

## Pemeriksaan dependency dan dasar (12 Des 2026, dari GitHub)

| Pemeriksaan | Hasil |
|---|---|
| FEAT-PAY-001 | `feat/pay-001` = `17bb077`; 826 lulus lokal (dilaporkan Pemilik). Memuat `feat/audit-001` dan `feat/prem-001`. |
| FEAT-DOC-003 | Dinyatakan DONE oleh Pemilik (12 Des 2026). `feat/doc-003` `d414ece` (12 Des 09:22) menyelaraskan tiga tempat ke SoT bagian 9: Contract bagian 10 butir (2), Contract bagian 13 test (2), dan baris T-2b di team log DOC-003 (rahasia kosong = 503 `fake_disabled`); errata DB tidak berubah. |
| Verifikasi tiga koreksi | Ketiganya sesuai SoT (503 `fake_disabled` untuk pembuatan pesanan dan webhook; 401 hanya bila `fake` dilayani penuh). Sisa penyebutan "rahasia kosong menolak semua event" tinggal sebagai riwayat revisi 2 dengan penanda. |
| Catatan lama "kode pembayaran belum boleh dimulai" | Di team log DOC-003 (`d414ece`) kalimat lama masih ada, diberi catatan 12 Des ("tidak lagi menggambarkan keadaan"); catatan itu belum menyebut DONE 12 Des. Berkas itu milik cabang `feat/doc-003`, tidak diubah dari `feat/pay-002`. Di cabang PAY-001/PAY-002 tidak ada catatan lama semacam itu. |
| Perubahan lain sejak rencana | DF-22 = Midtrans (SoT bagian 11): tidak mengubah PAY-002 (netral terhadap penyedia). Tidak ada perubahan pada PAY-001, Contract bagian 7, atau errata 1.3. |

## Pemetaan Contract bagian 13 (PAY-002) ke test (`PaymentWebhookTest`)

| Butir | Test |
|---|---|
| tanda tangan salah/hilang/body diubah = 401 tanpa baris dan tanpa efek | `tanda_tangan_salah_atau_hilang_401...` |
| webhook sama dua kali = diperpanjang sekali | `webhook_yang_sama_dua_kali...` |
| event berbeda untuk pesanan `paid`: ignored, tanpa inquiry, tanpa perpanjangan, baris `ignored` tercatat (C-2) | `event_berbeda_untuk_pesanan_yang_sudah_paid...` |
| `order_not_found`, `amount_mismatch` (webhook), pesanan tidak berubah | `pesanan_tidak_dikenal...`, `nominal_webhook_beda_atau_kosong...` |
| inquiry beda nominal ditolak permanen; inquiry gagal / belum paid = 503 tanpa baris, kiriman ulang diproses utuh | `nominal_inquiry_berbeda...`, `inquiry_gagal_503...`, `penyedia_belum_menyatakan_paid...` |
| urutan terbalik; paid setelah expired/failed (KP-3) | `urutan_terbalik...`, `paid_setelah_expired_atau_failed...`, `failed_untuk_pesanan_yang_sudah_expired...` |
| perpanjangan dari `max(T, premium_until)`, `activated_*` benar | `perpanjangan_dari_akhir_masa_lama...` |
| dua webhook bersamaan | `aktivasi_mengunci_pesanan_lalu_siswa...` (urutan kunci), `bentrok_kunci_unik...` (simulasi); serentak sungguhan: uji manual di bawah |
| premium aktif di request berikutnya; kelas dan sekolah tidak berubah | `paid_terverifikasi_diaktifkan...`, `hanya_tingkat_siswa...` |
| audit `premium_order_paid` (aktor siswa, `entity_type`, `entity_id`); audit gagal tidak membatalkan aktivasi | `paid_terverifikasi_diaktifkan...`; ketahanan audit sudah dicakup `AuditLogService` (D-16), tidak diuji ulang di sini |
| throttle webhook; body mentah; tanpa payload/rahasia di log | `throttle_per_ip...`, `log_tidak_memuat_payload...`, `tabel_event_tidak_menyimpan...`; body mentah: controller meneruskan `getContent()` (ditinjau; adapter menguji tanda tangan atas body, dicakup `tanda_tangan_salah...` dan `FakeGatewayContractTest`) |
| `fake` T-2b: tanpa flag / flag tanpa rahasia = 503, lengkap = diproses | `fake_tanpa_flag_atau_tanpa_rahasia_503...`, `paid_terverifikasi_diaktifkan...` |
| N-1, C-1 | `pesanan_pending_tanpa_payment_url...`, `failed_dan_expired_tanpa_nominal...` |
| batas ukuran 400; payload ditolak adapter 422; pencocokan penyedia | `body_melebihi_batas_400...`, `payload_bertanda_tangan_sah_tetapi_ditolak_adapter...`, `pesanan_milik_penyedia_lain...` |

## Daftar periksa keamanan internal (pembacaan statis, bukan review independen)

| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Verifikasi tanda tangan SEBELUM menulis apa pun ke database | OK: `handle()` memeriksa ukuran, penjaga gateway, lalu `verifyWebhook`; baris pertama yang menulis DB ada setelah itu |
| 2 | Body mentah dipakai untuk verifikasi | OK: controller meneruskan `getContent()`, tidak ada parse ulang sebelum adapter |
| 3 | Perbandingan waktu-konstan | OK di `FakeGateway` (`hash_equals`); WAJIB pada adapter nyata (diuji di test kontrak adapter PAY-004) |
| 4 | Idempotensi | OK: `UNIQUE (gateway, event_id)`, pengecekan baca, dan penanganan bentrok unik sebagai duplicate |
| 5 | Nominal pesanan dari database, bukan dari webhook | OK: pencocokan dengan `premium_orders.amount_idr`; durasi dari salinan pada pesanan |
| 6 | Tidak percaya status webhook untuk uang | OK: `paid` selalu dikonfirmasi `inquire` di luar transaksi; webhook sendiri tidak cukup mengaktifkan |
| 7 | Ordering kunci dan transaksi tunggal | OK (pesanan lalu siswa; event `processed` di transaksi yang sama); diuji lewat `DB::listen` |
| 8 | Replay event lama bertanda tangan sah | Tidak berdampak: event sama = duplicate; event `paid` baru untuk pesanan `paid` = ignored. Tidak ada toleransi waktu tanda tangan (adapter menentukan) |
| 9 | Enumerasi pesanan | Hanya pemanggil bertanda tangan sah yang mencapai `order_not_found`; tanda tangan diperiksa lebih dulu |
| 10 | DoS | Batas 64 KB (400), throttle 120/menit per IP. Batas request Vercel di atas itu tidak relevan. |
| 11 | `FakeGateway` di produksi | Penjaga tiga syarat (503); Production tidak memuat flag (runbook FEAT-RELEASE-001) |
| 12 | Log dan penyimpanan | Log hanya gateway, id pesanan; tidak ada payload, tanda tangan, atau rahasia (diuji); tabel event tanpa payload/PII (diuji) |
| 13 | CORS/CSRF | Server-ke-server tanpa `Origin`; grup `api/*` tidak memakai CSRF; CORS tidak menambah akses |
| 14 | Header IP di balik proxy | G-4: bergantung `TRUSTED_PROXIES`; belum terbukti |

## Uji manual yang tersisa

1. **Dua webhook serentak** (Preview, `fake` aktif): kirim dua `POST /api/v1/webhooks/payment` bersamaan dengan payload `paid` yang sama (dua terminal `curl &`, tanda tangan dihitung dari body). Harapan: satu `processed`, satu `duplicate`; `premium_until` bertambah sekali; satu baris event.
2. **Throttle di Preview:** kirim lebih dari 120 permintaan per menit dari satu IP; periksa 429 dan bahwa IP di log bukan IP proxy.

## Hasil lokal

Komputer lokal, PHP 8.3.30, cabang `feat/pay-002` (patch `FEAT-PAY-002.patch` di atas `17bb077`); dilaporkan Pemilik, 12 Des 2026:

- `php artisan migrate`: berhasil (`2026_12_10_100000_create_premium_plans_table`, `2026_12_10_100100_create_premium_orders_table`, `2026_12_12_100000_create_payment_webhook_events_table`).
- `php artisan test --filter=PaymentWebhookTest`: **28 lulus** (185 assertion), 54,61 detik.
- `php artisan test` penuh: **854 lulus, 0 gagal** (5.422 assertion), 350,48 detik (826 test lama + 28 test baru).

Belum terbukti (tetap terbuka): dua webhook yang benar-benar serentak, throttle per IP di Preview (`TRUSTED_PROXIES`), dan perilaku dengan penyedia nyata (FEAT-PAY-004).

**Baseline hasil ini:** `17bb077` (`feat/pay-001` sebelum N-1 dan N-2), **bukan gabungan dengan `c3b0aa9`** (PAY-001 terbaru; `c3b0aa9` belum ada di `feat/pay-002` pada `6ab900d`). Hasil ini **belum membuktikan gabungan** keduanya: angka gabungan baru dapat dipercaya setelah `feat/pay-001` terbaru digabung ke `feat/pay-002` dan suite diulang. Baris tabel dependency di atas ("FEAT-PAY-001 = `17bb077`") menggambarkan baseline hasil ini, bukan head `feat/pay-001` sekarang.
