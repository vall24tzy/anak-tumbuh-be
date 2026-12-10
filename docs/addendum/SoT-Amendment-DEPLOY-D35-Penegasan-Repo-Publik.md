# SoT-Amendment-DEPLOY-D35-Penegasan-Repo-Publik (ditandatangani Pemilik 10 Des 2026)

**Tanggal draf:** 9 Des 2026 · **Pemilik project:** Faisal Nisrina (Pemilik = Orang 2) · **Cabang (K6):** `docs/d35-public-repo` · **Sifat:** berkas **baru**. Tidak mengedit `SoT-Amendment-DEPLOY-D26-D33.md` yang sudah tertanda (bagian 10 dan 12, 10 Nov 2026).

**Peringatan asal-usul:** handoff v1 menyebut ada berkas bernama `SoT-Amendment-DEPLOY-D35-Penegasan-Repo-Publik.md`. Berkas itu **tidak ada** di repo dan tidak diterima Peninjau. Dokumen ini dibuat baru dari keputusan Pemilik dan fakta yang diperiksa. **Dokumen ini tidak mengklaim isi berkas lama itu.**

## 1. Keputusan Pemilik (dilaporkan; ditandatangani Pemilik 10 Des 2026)

Repo GitHub **tetap publik**. Jangan mengubah visibilitasnya tanpa persetujuan eksplisit baru dari Pemilik.

Alasan Pemilik:
- memantau perkembangan langsung lewat GitHub;
- Orang 1 dapat membagikan update tanpa mengirim ZIP;
- cara kerja kolaborasi yang sekarang lebih praktis.

Penegasan Pemilik: tetap publik **bukan** izin memasukkan rahasia ke repo.

Pemilik juga menyatakan (dilaporkan) bahwa nilai `DB_PASSWORD` lokal lama pada commit `38df220` **sudah diganti dan tidak berlaku lagi di mana pun**. Nilainya tidak dicatat di dokumen mana pun. Riwayat Git tidak ditulis ulang.

## 2. Keadaan yang diperiksa (Peninjau, 8 dan 9 Des 2026; pembacaan, bukan jaminan)

- Repo dapat dibaca tanpa kredensial dari sandbox Peninjau (`git ls-remote` dan `git clone` tanpa login). Pada saat pemeriksaan: 226 commit, 18 cabang.
- Pemindaian pola sederhana atas seluruh riwayat (kunci aplikasi, rahasia JWT, URL Postgres berkata sandi, token JWT, token GitHub, AWS, kunci privat, kunci Supabase, Vercel Blob, Anthropic, rahasia pembayaran): tidak ada kecocokan, **kecuali** satu nilai `DB_PASSWORD` (8 karakter) di `.env.example` commit `38df220` (28 Agu 2026, "first commit"). Nilai itu tertangkap hanya pada pemeriksaan lanjutan; pemindaian pertama melewatkannya. Laporan Peninjau sebelumnya yang menyebut tidak ada sandi database **keliru** dan dikoreksi di sini.
- Tidak ada berkas `.env`, dump, arsip, `.xlsx`, `.csv`, atau `.docx` yang pernah masuk riwayat. Seeder hanya berisi data referensi. Postman environment: `sa_password` kosong di semua kemunculan.
- **Batas pemeriksaan:** hanya pola; tidak memeriksa PR, issue, fork, log Actions, cabang yang sudah dihapus, dan tidak memindai khusus nama siswa nyata atau format token QR. Pemindaian ini **tidak** menjamin repo aman.

## 3. Riwayat keputusan D-35 (kutipan dari dokumen; tidak diubah)

Dari `SoT-Amendment-DEPLOY-D26-D33.md` bagian 11 dan Task Board Deployment: D-35 semula "Repo dijadikan privat tanpa perubahan lain" dengan catatan: ganti password lokal yang pernah terbuka, pindai riwayat untuk rahasia lain, tambahkan collaborator, izinkan Vercel membaca repo privat. Board v1.14 (17 Nov 2026) mencatat D-35 **dilaksanakan** (repo privat, uji akses publik 404, Orang 1 dan Orang 2 collaborator, satu fork milik teman Orang 2 yang bukan collaborator tetap menyimpan riwayat lama dan dicatat sebagai risiko yang diterima). Board v1.7 mencatat repo dimiliki akun teman Orang 2, sehingga perubahan visibilitas dilakukan atau disetujui pemilik repo.

**Keadaan sekarang berbeda:** repo publik (bagian 2) atas keputusan Pemilik (bagian 1). Dokumen yang masih menyebut repo privat menjadi usang pada bagian itu dan diperbarui di Task Board Deployment v1.16.

## 4. Mitigasi yang berlaku (keputusan Pemilik)

- Aktifkan secret scanning dan push protection GitHub bila tersedia.
- Jalankan pemindai kredensial khusus (mis. gitleaks) atas seluruh riwayat dan cabang. **Belum dijalankan.**
- Jangan commit password, token, rahasia bypass, atau `PAYMENT_FAKE_WEBHOOK_SECRET`.
- Jangan masukkan data siswa sungguhan atau dump database.

## 5. Paparan non-rahasia yang diketahui (informasi, bukan keputusan)

Hostname deployment Preview (`*.vercel.app`) tertulis di dokumen dan koleksi Postman; nama pengguna Super Admin bawaan di seeder dan Postman environment; `DEPLOY-SECURITY-001` dan `security-001-env.md` mendaftar advisory composer yang diterima Pemilik; nama proyek Vercel, region, dan detail proteksi di team log; path lokal `D:\anaktumbuh` dan alamat email di berkas (sebagian dari paket vendor; satu alamat belum diklasifikasikan). Per D-37, Vercel Authentication dimatikan sementara selama integrasi FE dan **wajib dinyalakan kembali sebelum data nyata masuk**; kondisi aktualnya belum terverifikasi.

## 6. Belum terverifikasi

- Tanggal repo dibuka kembali setelah dijadikan privat (17 Nov 2026).
- Pemegang akses admin repo (board menyebut akun teman Orang 2).
- Apakah sandi lama pada `38df220` benar-benar tidak berlaku: hanya pernyataan Pemilik.
- Apakah secret scanning dan push protection aktif; hasil gitleaks.
- Isi riwayat fork milik teman Orang 2 (tidak dapat diperiksa dari sisi repo).
- Kondisi aktual Vercel Authentication dan konfigurasi env Preview (E1 dan E5).

## 7. Catatan untuk Pemilik (bukan keputusan baru)

Handoff v1 menyebut penegasan repo publik awal mensyaratkan repo diprivatkan sebelum data nyata atau kunci pembayaran produksi masuk atau go-live. Berkas penegasan itu tidak tersedia, dan keputusan 9 Des menyatakan repo tetap publik dengan perubahan hanya atas persetujuan eksplisit baru. Dokumen ini **tidak** mencatat syarat lama itu sebagai syarat otomatis. Peninjau akan mengingatkan Pemilik pada gerbang FEAT-RELEASE-001 agar visibilitas ditinjau saat itu; keputusan tetap di Pemilik.

## 8. Persetujuan

| Keputusan | Disetujui oleh | Tanggal |
|---|---|---|
| Bagian 1 (repo tetap publik; mitigasi bagian 4) | Faisal Nisrina (Pemilik = Orang 2) | 10 Des 2026 |

**Catatan pencatatan tanda tangan:** nama dan tanggal pada baris persetujuan dokumen ini dimasukkan oleh Claude Peninjau atas instruksi tertulis eksplisit Pemilik (percakapan Peninjau, 10 Des 2026). Ini bukan tanda tangan tulisan tangan; keabsahannya bertumpu pada instruksi Pemilik tersebut dan riwayat commit repo.
