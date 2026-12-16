# TEST-003A: koleksi uji API FEAT-TEST-001A (bagian A sampai E)

**Status: DRAF, belum dijalankan terhadap BE uji.** Hasil resmi hanya dari komputer Pemilik; tabel hasil di bawah sengaja kosong. Koleksi: `TEST-003A.postman_collection.json` (235 request). Sumber kasus: `FEAT-TEST-001-draf-kasus-uji.md` bagian A sampai E. Bagian F, G (regresi, cetak dan pindai) tidak termasuk; bagian H sampai L ada di TEST-003B.

## Cakupan

| Bagian | Isi | Request |
|---|---|---|
| 00 | Login akun uji, pencarian id, dan prasyarat status premium akun uji | 00.1 sampai 00.17 |
| A | Kartu QR sekelas `POST /rombels/{id}/qr-cards` | A0.x, A1 sampai A15 |
| B | Kecamatan dan kabupaten sekolah, `/auth/me` staf | B1 sampai B10 |
| C | Premium tiga tingkat (Super Admin) | C0.x, C1 sampai C8 |
| D | Siswa premium dan non-premium pada endpoint terkunci | D0.x, D1 sampai D7 |
| E | Ranking campuran | E0.x, E1 sampai E5 |

## Kasus yang tidak dapat diuji lewat API

Ditandai di koleksi sebagai request `[TIDAK DAPAT DIUJI LEWAT API]` dengan tes berstatus *skipped* (5 asersi dilewati pada tiap run). Jangan dihitung lulus.

| Kasus | Alasan | Cara memeriksa |
|---|---|---|
| A13 | audit `qr_regenerate` tidak punya endpoint | kueri SQL 1 |
| B1 (bagian "tanpa baris audit"), B2 (audit per field) | idem | kueri SQL 2 |
| C4 (batas tepat `until == T`, T+1, T-1) | butuh jam beku di server | ditutup PHPUnit `PremiumResolverTest` dan `PremiumListFilterEquivalenceTest`; koleksi hanya menguji pemotongan pecahan detik dan offset zona (C4.2, C4.3) |
| C6 | audit premium tidak punya endpoint | kueri SQL 3 |

Sebagian: **A4** membuktikan "token tidak berubah" lewat `qr_regenerated_at` (hash token tidak terbaca lewat API).

## Prasyarat

1. BE uji berisi cabang `deploy/feat-integ-001` (migrasi 6 berkas dan `PremiumPlanSeeder` sudah jalan; tabel kebiasaan terisi).
2. Akun uji dari `scripts/buat-akun-uji.php` sudah ada (tabel di `docs/addendum/FEAT-INTEG-001.md` bagian 5), tanpa diubah premiumnya: siswa `9999000001`, `...03`, `...04` premium (perorangan, rombel, sekolah), `...02` tidak. Skrip menyegarkan masa premium +1 tahun tiap dijalankan.
3. **Password akun uji dan alamat BE uji diberikan Pemilik; jangan ditulis di berkas.**
4. Satu IP, satu penguji: batas login 5 per menit per IP dihitung bersama (lihat "Catatan jalannya").

## Variabel koleksi

| Variabel | Isi |
|---|---|
| `base_url` | alamat BE uji tanpa garis miring akhir (**isi sendiri**) |
| `password_uji` | `AKUN_UJI_PASSWORD` (**isi sendiri**) |
| `sa_username`, `hm_a_nip`, `hm_b_nip`, `t_a1_nip`, `t_b1_nip`, `s_*_nisn` | username akun uji (nilai bawaan sesuai skrip) |
| `kec_a`, `kab_a` | `Pangalengan`, `Kabupaten Bandung Barat` (nilai sekolah A pada skrip; ubah bila skrip diubah) |
| `login_per_window`, `login_window_ms` | pengaturan penjedaan login (bawaan 4 per 62 dtk); jangan diubah |
| `run_id`, `login_hist`, `*_iso`, `tok_*`, id lain | diisi otomatis saat dijalankan |

## Cara menjalankan

**Newman (Git Bash)**, dari folder repo:

```bash
npm install -g newman
read -rs PW; export PW
newman run docs/testing/TEST-003A.postman_collection.json \
  --env-var base_url=https://<alamat-be-uji> --env-var password_uji="$PW" \
  --timeout-request 150000 --reporters cli,json --reporter-json-export hasil-003a.json
```

Perkiraan 4 sampai 5 menit. Jangan memakai `--bail` dan jangan menambah `--delay-request`.

**Postman**: Import berkas koleksi, buka tab *Variables* koleksi, isi `base_url` dan `password_uji` (Current value), lalu *Run collection* dengan urutan bawaan. Jangan hapus centang request, jangan acak urutan.

Urutan wajib: 00, A, B, C, D, E. Folder D dan E memakai dunia uji yang dibangun folder C.

## Catatan jalannya

- **Login dijeda otomatis** oleh skrip pra-request (maksimal 4 login per 62 detik; batas BE 5 per menit per IP dan per identitas). Karena itu run terasa berhenti beberapa kali; itu normal.
- **A11 (throttle `qr-cards`) memakai Guru B1 dan batas per menit.** Tunggu minimal 1 menit antar run, dan jangan menjalankan koleksi lain yang memanggil `qr-cards` dengan akun yang sama.
- **Data baru tiap run, tidak ada API hapus**: 3 sekolah (X1, X2, W), 2 kepala sekolah, 3 guru, 4 rombel, 10 siswa (nama memuat `run_id`). Akun uji tetap tidak diubah (hanya dibaca; kartu QR dibuat pada rombel baru, bukan pada "Uji Kartu QR"). Data uji menumpuk; itu diterima di BE uji.
- Nama request A sampai E mengikuti ID kasus draf (mis. `A6`, `C5`, `E5.2b`); satu request dapat menutup beberapa ID (mis. `A1 + A10 + A14`).
- **Request 00.17 memeriksa status premium keempat akun uji** (siswa `...01` premium perorangan, `...02` tanpa premium, `...03` premium rombel, `...04` premium sekolah). Bila gagal, status akun uji sudah berubah (kedaluwarsa atau diubah koleksi/pengguna lain): jalankan `scripts/buat-akun-uji.php` lalu ulangi koleksi; tanpa itu bagian D ikut gagal. Untuk mencari siapa yang mengubah siswa `...01`:

  ```sql
  SELECT a.id, a.created_at, u.username AS pelaku
  FROM audit_logs a JOIN users u ON u.id = a.actor_user_id
  WHERE a.action = 'student_premium_update' AND a.entity_type = 'student'
    AND a.entity_id = (SELECT id FROM students WHERE nisn = '9999000001')
  ORDER BY a.id DESC LIMIT 10;
  ```
- `run_id` tercetak pada nama test di request 00.1 (`run_id = ...`); dipakai pada kueri SQL di bawah.

## Pemetaan kasus draf ke request

| Kasus | Request | Status |
|---|---|---|
| A1, A10, A14 | `A1 + A10 + A14`, `A5`, `A14 (Super Admin)` | diuji |
| A2, A3, A4, A5 | `A2`, `A3`, `A4`, `A5` | diuji (A4 sebagian, lihat atas) |
| A6, A7, A8, A9 | `A6`, `A7.1`-`A7.2`, `A8.1`-`A8.3`, `A9.1`-`A9.3` | diuji |
| A11 | `A11.1`-`A11.6`, `A11.7 + A15` | diuji |
| A12 | `A12.1`-`A12.3` | diuji |
| A13 | `A13` | tidak dapat diuji lewat API |
| A15 | `A5`, `A11.7 + A15` | diuji (sekolah terisi dan null) |
| B1, B2 | `B1.1`, `B1.2`, `B1.4`, `B2.1`-`B2.4` | diuji; audit: tidak dapat diuji lewat API (`B1.3`, `B2.5`) |
| B3, B4, B5, B6 | `B3.1`-`B3.3`, `B4.1`-`B4.5`, `B5.1`-`B5.4`, `B6.1`-`B6.5` | diuji |
| B7, B8, B9, B10 | `B7.1`-`B7.2`, `B8`, `B9.1`-`B9.4`, `B10` | diuji |
| C1, C2, C3 | `C1.1`-`C1.5f`, `C2.1`-`C2.4`, `C3` | diuji |
| C4 | `C4.1` (tidak dapat diuji), `C4.2`, `C4.3` | sebagian |
| C5 | `C5 ...` (5 endpoint x 4 pemanggil) | diuji |
| C6 | `C6` | tidak dapat diuji lewat API |
| C7, C8 | `C7.1`-`C7.4`, `C8.1`-`C8.4` | diuji |
| D1 sampai D7 | `D1`, `D2`, `D3.1`-`D3.8`, `D4.0`-`D4.7`, `D5.1`-`D5.4`, `D6.1`-`D6.2`, `D7` | diuji |
| E1 sampai E5 | `E1.1`-`E1.2`, `E2`, `E3.1`-`E3.2`, `E4.1`-`E4.2`, `E5.1`-`E5.5b` | diuji |

## Kueri SQL untuk audit (jalankan Pemilik di database uji; `<run_id>` dari request 00.1)

Kolom `audit_logs`: `actor_user_id`, `action`, `target_user_id`, `entity_type`, `entity_id`, `created_at`.

**1. A13**: satu baris `qr_regenerate` per siswa yang menerima kartu; tidak ada untuk siswa `inactive`/`graduated` maupun request yang gagal.

```sql
SELECT u.username, count(*) AS baris
FROM audit_logs a JOIN users u ON u.id = a.target_user_id
WHERE a.action = 'qr_regenerate' AND u.username LIKE '97<run_id>%'
GROUP BY u.username ORDER BY u.username;
```
Harapan: tiga baris: `97<run_id>01` = 2 (kartu sekelas + regenerate A12.1), `...02` = 1, `...03` = 1. Tidak ada `...04` dan `...05`.

**2. B1 dan B2**: ganti `<id X1>` dan `<id X2>` dengan id sekolah `Uji 003A X1...` dan `Uji 003A X2...` (nama memuat `run_id`).

```sql
SELECT action, count(*) FROM audit_logs
WHERE entity_type = 'school' AND entity_id = <id X1> GROUP BY action ORDER BY action;
SELECT count(*) FROM audit_logs WHERE entity_type = 'school' AND entity_id = <id X2>;
SELECT count(*) FROM audit_logs WHERE action = 'school_name_update' AND created_at >= '<waktu mulai run>';
```
Harapan: `school_kabupaten_update` = 4, `school_kecamatan_update` = 5; X2 = 0 (create sekolah tidak diaudit); `school_name_update` = 2 pada jendela waktu run (`school_name_update` tidak memuat `entity_*`).

**3. C6**: ganti `<id W>` dengan id sekolah `Uji 003A W...`.

```sql
SELECT action, entity_type, count(*) FROM audit_logs
WHERE (entity_type = 'school' AND entity_id = <id W>)
   OR (entity_type = 'rombel' AND entity_id IN (SELECT id FROM rombels WHERE school_id = <id W>))
GROUP BY action, entity_type ORDER BY action;
SELECT s.fullname, count(*) FROM audit_logs a JOIN students s ON s.id = a.entity_id
WHERE a.action = 'student_premium_update' AND a.entity_type = 'student' AND s.school_id = <id W>
GROUP BY s.fullname ORDER BY s.fullname;
```
Harapan: `school_premium_update` = 4, `rombel_premium_update` = 6; siswa: `Wa Satu` 3, `Wb Dua` 5, `Wc Tiga` 2, `Wd Empat` 1, `We Lima` 2. Nilai yang sama (mis. bulk kedua C1.5b, `null` pada yang sudah `null`) tidak menulis baris; permintaan ditolak (403/404/422) tidak menulis baris.

## Pembanding di sandbox (bukan hasil resmi)

Koleksi (234 request pada versi yang dijalankan) dijalankan dengan Newman 6.2.3 terhadap `deploy/feat-integ-001` (510dba9) di server lokal (PHP 8.3.6, PostgreSQL 16) dengan akun uji dari `scripts/buat-akun-uji.php`: 448 asersi, 0 gagal, 5 dilewati, 4 menit 16 detik; versi sebelumnya juga dua kali berturut-turut tanpa gagal (dapat diulang). Delapan mutasi sengaja pada aplikasi (urutan kartu, kartu terbit dua kali, gerbang premium, kunci `school` siswa, batas 100 karakter, `poin` tidak tersamar, ranking tanpa penyaring premium, tingkat sekolah diabaikan) semuanya membuat koleksi gagal pada kasus yang tepat. Request 00.17 (ditambahkan setelah run pertama di BE uji) diuji terpisah pada folder 00: lulus saat akun uji sesuai skrip dan gagal dengan pesan jelas saat `premium_until` siswa `...01` dikosongkan. Bukan bukti terhadap BE uji.

## Tabel hasil (diisi Pemilik)

Run 1: 17 Des 2026 06.12 WIB, Newman, `https://anaktumbuh-qc2jjmab5-nisrina1.vercel.app`, 4 menit 59,8 detik, rata-rata respons 246 ms. Jumlah asersi sudah termasuk yang dilewati.

| Bagian | Tanggal | Alamat BE uji | Request | Asersi | Gagal | Dilewati | Catatan |
|---|---|---|---|---|---|---|---|
| 00, A | 17 Des 2026 | anaktumbuh-qc2jjmab5-nisrina1 | 54 | 106 | 0 | 1 | A13 audit (tidak dapat diuji lewat API) |
| B | 17 Des 2026 | idem | 35 | 68 | 0 | 2 | B1.3, B2.5 audit |
| C | 17 Des 2026 | idem | 83 | 153 | 0 | 2 | C4.1, C6 |
| D | 17 Des 2026 | idem | 42 | 83 | 8 | 0 | 8 gagal pada satu akun: siswa `9999000001` (id 925) `premium_until` null di BE uji, sehingga D1, D2 (rombel dan angkatan), D3.1, D3.5 gagal; siswa premium rombel dan sekolah lulus. Penyebab perubahan belum diketahui; koleksi tidak menyentuh akun itu selain login |
| E | 17 Des 2026 | idem | 20 | 38 | 0 | 0 | |
| **Total run 1** | | | **234** | **448** | **8** | **5** | |
| Run 2 (setelah `scripts/buat-akun-uji.php`) | | | | | | | |
| Kueri SQL 1 (A13) | | | | | | | belum dijalankan |
| Kueri SQL 2 (B1, B2) | | | | | | | belum dijalankan |
| Kueri SQL 3 (C6) | | | | | | | belum dijalankan |

Pengamatan: lima request memakan 4,4 sampai 5,0 detik (00.1 `/up`, 00.8 dan 00.12 login, C0.15 login, A12.3 login QR); sisanya jauh di bawah satu detik. Penyebabnya belum diselidiki (kemungkinan awal dingin fungsi Vercel).
