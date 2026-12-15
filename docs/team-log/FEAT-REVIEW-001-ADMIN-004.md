# FEAT-REVIEW-001 (sebagian) — Pemeriksaan pembanding FEAT-ADMIN-004

**Tanggal:** 15 Des 2026 · **Pemeriksa:** Claude (akun BE-4), atas permintaan pengembang backend · **Sifat:** pembacaan kode ditambah test pembanding di sandbox.

Ini pemeriksaan pembanding oleh Claude, **bukan review independen** dan bukan validasi lokal. Pada tabel review di `FEAT-ADMIN-004.md`, pemeriksa sama dengan penulis kode; catatan ini adalah pemeriksaan pertama dari sisi lain.

## Dasar

| Hal | Nilai |
|---|---|
| Cabang diperiksa | `origin/deploy/feat-admin-004` `6e39fc5` (kode `28f2b87`, basis gabungan `fc07b28` = `b4ac975` + `a877add`) |
| Dokumen | `docs/team-log/FEAT-ADMIN-004.md`, `docs/addendum/FEAT-ADMIN-004.md`, addendum Contract `FEAT-Student-Import-AllOrNothing` bagian 6 (`origin/docs/feat-admin` `7ba7550`) |
| Cabang catatan | `docs/feat-review-004` dari `5258c83` |

Nomor baris di bawah mengacu ke `6e39fc5`. Singkatan: `SS` = `app/Services/Student/StudentService.php`, `LSR` = `app/Http/Requests/Student/ListStudentsRequest.php`, `PR` = `app/Services/Premium/PremiumResolver.php`, `SLSA` = `tests/Feature/Student/StudentListSuperAdminTest.php`.

## Hasil per butir

| # | Butir | Hasil | Bukti |
|---|---|---|---|
| 1 | Filter `school_id`, `rombel_id`, `q`, `premium`; AND; 422; urutan `id`; `meta.total` | **Sesuai**, kecuali satu kasus tepi (T-1) | Validasi `LSR:26-29`; filter `SS:116-139` (`q`: `ILIKE` mengandung `SS:131`, NISN diawali `SS:132`, escape `SS:128`); `orderBy('id')` sebelum `paginate` `SS:89`; `SLSA:35-125`, `:188`, `:207` |
| 2 | Kesetaraan filter premium dengan `PremiumResolver` | **Sesuai** (catatan T-2) | `PR:128-147` dan `PR:164-181`; join pembanding `PR:68-85`; `tests/Feature/Premium/PremiumListFilterEquivalenceTest.php` (grid `null`, T-1, T, T+1 pada tiga tingkat, pecahan detik, tanpa assignment, tahun tidak aktif, `ended`, dua tahun); uji mutasi di bawah |
| 3 | Parameter baru diabaikan untuk Headmaster, Teacher, Student | **Sesuai** | `LSR:21-23`; penjaga kedua `SS:85-87`; `SLSA:227` (hasil identik, termasuk parameter sampah) |
| 4 | `premium_sources` dan `rombel` hanya Super Admin; tanpa query per baris | **Sesuai** | `SS:98-103`; `StudentListResource.php:32-37`; `StudentResource.php:62`; `rombel` satu query per halaman `SS:147-177` (tahun ajaran aktif sekolah siswa); jumlah query konstan 2 vs 30 baris `SLSA:255` |
| 5 | Tanpa skema atau migrasi; tanpa kebocoran lintas role | **Sesuai** | `git diff --name-only fc07b28 6e39fc5`: tidak ada migration, route, atau composer; scope role di `SS` tidak berubah; `detail_siswa_tidak_memuat_kunci_rombel` `SLSA:177` |
| 6 | Penyebab tiga test gagal; perbaikan tanpa mengubah logika aplikasi | **Sesuai** | Lihat bagian tersendiri |

## Butir 6: tiga test gagal

Ketiganya gagal juga pada basis `fc07b28` (tanpa kode ADMIN-004): `PremiumEndpointsTest` 1 gagal 25 lulus, `SchoolKecamatanKabupatenTest` 2 gagal 21 lulus. Penyebab di log ADMIN-004 benar.

| Test | Penyebab | Perbaikan |
|---|---|---|
| `premium_until_bukan_fillable_dan_tidak_masuk_allowlist` (`PremiumEndpointsTest.php:506`) | Test melarang teks `premium_until` di `UpdateSchoolRequest.php` (`:514`); teks itu ada di komentar (`:15`). `$allowed` tidak memuatnya | Ubah komentar saja |
| `kolom_kecamatan_dan_kabupaten_..._tanpa_premium_until` (`SchoolKecamatanKabupatenTest.php`) | Baris `:73` mengharapkan kolom `schools.premium_until` belum ada; kini ada (FEAT-PREM-001) | Hapus asersi `:73` |
| `urutan_field_resource_..._tanpa_premium_until` (`:473`) | Mengharapkan `kabupaten` paling akhir (`:480`, `:484`, `:487`) dan `premium_until` tidak ada (`:490`). `SchoolResource.php:21-25` sudah berurutan `kecamatan, kabupaten, premium_until`, sesuai urutan yang ditetapkan | Asersi tiga kunci terakhir; hapus asersi `:490` |

Perbaikan ini disimulasikan di sandbox lalu dibuang: `PremiumEndpointsTest` 26 lulus, `SchoolKecamatanKabupatenTest` 23 lulus. Yang diubah hanya satu komentar dan asersi test; **logika aplikasi tidak berubah**. Saat diperbaiki di FEAT-INTEG-001, dua nama method "tanpa premium until" sebaiknya ikut disesuaikan karena tidak lagi tepat.

## Temuan

| ID | Tingkat | Temuan | Dampak | Saran |
|---|---|---|---|---|
| T-1 | Rendah | `q` berisi byte bukan UTF-8 (mis. `?q=a%FF`) menghasilkan **500 `internal_error`**, bukan 422. PostgreSQL menolak parameternya (`SQLSTATE[22021]`). Aturan `q` di `LSR:28` tidak memeriksa encoding | Hanya Super Admin (role lain: 200, parameter diabaikan). Tidak ada data bocor atau berubah; hanya respons menyalahi "nilai tidak valid = 422" | Tambah `'regex:/\A.*\z/su'` pada aturan `q` dan satu kasus di `nilai_filter_tidak_valid_ditolak_422`. Dicoba di sandbox lalu dibuang: 422, `SLSA` 12 lulus. Keputusan Anda: kerjakan sekarang atau di FEAT-INTEG-001 |
| T-2 | Catatan | Waktu acuan T dibaca dua kali: oleh filter (`SS:137`) dan oleh `attach()` (`SS:99`) | Bila `premium_until` kedaluwarsa tepat di antara keduanya, satu item pada `premium=active` bisa tampil `is_premium: false`. Sangat sempit, tidak menyentuh data. Dari pembacaan kode, tidak direproduksi | Tidak perlu tindakan |

Catatan, bukan temuan: filter `rombel_id` memakai assignment `active` pada tahun ajaran mana pun, sedangkan field `rombel` hanya tahun ajaran aktif. Ini disengaja, tertulis di addendum ADMIN-004 bagian 3, dan tidak bertentangan dengan bagian 6 Contract.

Tidak diperiksa: waktu respons (probe `RUN_PERF=1` tidak dijalankan ulang; angka di log ADMIN-004 tidak diverifikasi), perilaku di Preview/Supabase, Tugas FE, dan apakah kasus seperti T-1 ada di endpoint lain.

## STATUS EKSEKUSI

**Hasil lokal pengguna untuk pemeriksaan ini belum ada.** Angka lokal di log ADMIN-004 (824 lulus, 3 gagal, 1 dilewati) adalah dari pengerjaan task, bukan dari pemeriksaan ini.

Sandbox, hanya pembanding (PHP 8.3.6, PostgreSQL 16, `composer install` dari lock), pada `6e39fc5`:

- `StudentListSuperAdminTest`, `PremiumListFilterEquivalenceTest`, `PremiumFieldsTest`: 25 lulus (749 assertion).
- Suite penuh: **816 lulus, 11 gagal, 1 dilewati**. 8 gagal lingkungan (`Deploy\TrustedProxies*`, `Security\EnforceHttpsTest`), 3 test pada butir 6.
- Uji mutasi predikat premium, masing-masing membuat test kesetaraan gagal: tanpa `is_active`; `>` menjadi `>=` pada tingkat siswa, sekolah, dan rombel; tanpa `status = 'active'`; tanpa `IS NOT NULL` pada tingkat siswa.

Tidak ada kode, test, atau migrasi yang diubah di cabang ini; satu-satunya berkas baru adalah catatan ini.
