# FEAT-INTEG-001: gabungan cabang FEAT, BE uji, dan akun uji

**Tanggal:** 15 Des 2026 · **Dasar:** Board Fitur v2.0 rev8 baris FEAT-INTEG-001; HANDOFF-BE v3 bagian 5.4. **Cabang:** `deploy/feat-integ-001` dari `deploy/vercel-pilot` (e98fc26). Ini BUKAN rilis (FEAT-RELEASE-001).

## 1. Urutan merge dan konflik
`feat/audit-001` d27c557, `deploy/feat-school-001-audit` 1bcabde, `deploy/feat-school-002` d473c56, `deploy/feat-qr-001` df5a452, `feat/prem-001` b4ac975, `feat/prem-002` b8c323f, `deploy/feat-admin-001` a877add, `deploy/feat-qr-002` e4f682c, `deploy/feat-admin-002` 7fd0fd8, `deploy/feat-admin-002c` 59ad536, `deploy/feat-admin-003` 0c97bd2, `deploy/feat-admin-004` 6e39fc5, `feat/pay-001` c3b0aa9, `feat/pay-002` ed06979, `deploy/vercel-security-002` 9aa5426, `feat/doc-003` 36ef6c1. Cabang `docs/*` tidak ikut.

| Merge ke | Berkas konflik | Penyelesaian |
|---|---|---|
| 5 `feat/prem-001` | `SchoolResource.php` | urutan `kecamatan`, `kabupaten`, `premium_until` |
| 12 `deploy/feat-admin-004` | `PremiumResolver.php` | method PREM-002 dan `whereEffectivelyPremium()` ADMIN-004 keduanya dipertahankan, isi tidak diubah |
| 13 `feat/pay-001` | `AppServiceProvider.php`, `bootstrap/app.php` | limiter dan alias kedua sisi digabung |

`PremiumResolver.php` tidak ada pada daftar konflik sebelumnya (uji merge 12 Des belum memuat ADMIN-004 akhir). Tidak ada konflik pada `FEAT-*.md`.

## 2. Perubahan di luar merge
| Perubahan | Sifat |
|---|---|
| Komentar `UpdateSchoolRequest.php` tidak lagi memuat teks `premium_until` | komentar |
| Dua test `SchoolKecamatanKabupatenTest`: urutan akhir `kecamatan, kabupaten, premium_until`; asersi "kolom premium_until belum ada" dihapus | ekspektasi test |
| `PremiumResolverTest` "attach memakai satu query": ditambah `freezeNow()` | test |
| T-1: aturan `q` pada `ListStudentsRequest` ditambah `regex:/\A.*\z/su`; `q=a%FF` kini 422 (dulu 500) | logika validasi |
| `.env.example`: `PAYMENT_RETURN_URL` sementara | konfigurasi contoh |
| `scripts/buat-akun-uji.php` | alat data uji, bukan seeder produksi |

**Bom waktu test:** `PremiumResolverTest` "attach memakai satu query" gagal pada `feat/prem-001` sendiri sejak 15 Des 2026 03.00 UTC, karena tidak membekukan waktu sedangkan fixture kedaluwarsa `2026-12-10 + 5 hari`. Suite juga dijalankan dengan jam uji 1 Juni 2027: tidak ada kegagalan lain selain 8 test lingkungan.

## 3. Migrasi (sebelum deploy kode)
Enam migrasi baru, lewat `pgsql_direct` (session pooler 5432): kolom entity `audit_logs`; `schools.kecamatan/kabupaten`; `premium_until` siswa, rombel, sekolah; `premium_plans`; `premium_orders`; `payment_webhook_events`. Lalu `PremiumPlanSeeder`. Jalur upgrade dari skema `e98fc26` diuji di sandbox: tepat 6 migrasi tertunda, data lama tetap.

## 4. Variabel environment Vercel
| Nama | Scope | Nilai |
|---|---|---|
| `PAYMENT_GATEWAY` | Preview | `fake` |
| `PAYMENT_FAKE_ENABLED` | **Preview saja** | `true` |
| `PAYMENT_FAKE_WEBHOOK_SECRET` | Preview saja | acak (rahasia) |
| `PAYMENT_RETURN_URL` | Preview dan Production | `https://anak-tumbuh-fe.vercel.app/dashboard/student/premium/return` |
| `PAYMENT_MIN_AMOUNT_IDR` | Preview | `1` |
| `PAYMENT_ORDER_TTL_MINUTES` | Preview | `1440` |
| `CORS_ALLOWED_ORIGINS` | Preview | daftar origin FE, persis `skema://host` tanpa wildcard dan tanpa path, dipisah koma. Sudah diketahui: `https://anak-tumbuh-guru.vercel.app`, `https://anak-tumbuh-kepalasekolah.vercel.app`. Aplikasi Siswa dan Super Admin: **diisi Pemilik, tidak ditebak** |

## 5. Akun uji
`scripts/buat-akun-uji.php` (password lewat `AKUN_UJI_PASSWORD`, tidak di repo).

| Role | Username | Keterangan | Premium |
|---|---|---|---|
| super_admin | `uji_superadmin` | | - |
| headmaster | `999900000000000001`, `...002` | SD Uji Akun A (kecamatan `Pangalengan`, kabupaten `Kabupaten Bandung Barat`), B (keduanya `null`) | - |
| teacher | `999900000000000011` s.d. `...014` | rombel Uji Biasa, Uji Rombel Premium, Uji Sekolah Premium, Uji Kartu QR | - |
| student (login NISN) | `9999000001` | Uji Biasa | ya, perorangan |
| student | `9999000002` | Uji Biasa | tidak |
| student | `9999000003` | Uji Rombel Premium | ya, rombel |
| student | `9999000004` | Uji Sekolah Premium (sekolah B) | ya, sekolah |
| student | `9999000011` s.d. `...013` | Uji Kartu QR (sekolah A); belum pernah punya QR, sehingga kartu sekelas menghasilkan `qr_payload` asli | tidak |

## 6. Endpoint baru untuk FE (di BE uji)
- `GET|POST /api/v1/premium/orders`, `GET /api/v1/premium/orders/{id}`
- `GET|POST /api/v1/premium/plans`, `PATCH /api/v1/premium/plans/{id}`
- `PATCH /api/v1/students/{id}/premium`, `POST /api/v1/students/premium/bulk`
- `PATCH /api/v1/rombels/{id}/premium`, `PATCH /api/v1/schools/{id}/premium`
- `POST /api/v1/rombels/{rombel_id}/qr-cards`
- `GET /api/v1/schools/{school_id}/rombels`
- `POST /api/v1/webhooks/payment` (dipanggil penyedia, bukan FE)

Guru `999900000000000014` memakai `POST /api/v1/rombels/{rombel_id}/qr-cards` pada rombel Uji Kartu QR. Kartu sekelas hanya memproses siswa yang belum pernah punya QR, jadi panggilan kedua kosong; `AKUN_UJI_RESET_QR=ya php scripts/buat-akun-uji.php` mengembalikan ketiganya ke kondisi belum punya QR. Akun yang sudah ada tidak diubah passwordnya; kecamatan dan kabupaten kedua sekolah uji disegarkan pada tiap run.

Perubahan perilaku yang perlu diketahui FE: batas import 100 baris; preview import Student wajib `rombel_id`; commit Student all-or-nothing; gamifikasi dan ranking Student non-premium 403 `premium_required`; `GET /students` Super Admin punya filter baru. Kontrak rinci: addendum masing-masing task.
