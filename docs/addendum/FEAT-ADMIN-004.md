# FEAT-ADMIN-004: daftar siswa Super Admin (`GET /api/v1/students`)

**Tanggal:** 13 Des 2026 · **Dasar:** keputusan K2; addendum Contract `FEAT-Student-Import-AllOrNothing` bagian 6; Board Fitur v2.0 baris 23; Matrix v5.4 DRAF_2 #9. **Cabang:** `deploy/feat-admin-004` = `feat/prem-001` (b4ac975) + `deploy/feat-admin-001` (a877add; patch juga diperiksa pada 3b34392). Tanpa endpoint baru, migration, atau dependensi composer.

## 1. Perilaku
Query baru, **hanya Super Admin**, digabung dengan AND:

| Query | Aturan |
|---|---|
| `school_id` | integer, harus ada |
| `rombel_id` | integer, harus ada; siswa dengan assignment `active` di rombel itu |
| `q` | 2 sampai 100 karakter; nama mengandung `q` (tanpa membedakan huruf besar kecil) atau NISN diawali `q`; `%`, `_`, `\` dibaca harfiah |
| `premium` | `active` atau `inactive`; status efektif sekarang |

Nilai tidak valid (termasuk `q=` kosong) = 422 `validation_failed`. Paginasi, urutan `id` naik, dan bentuk `meta` tidak berubah; `meta.total` mengikuti filter.

Item Super Admin ditambah `premium_sources` {student, rombel, school} dan, paling akhir, `rombel` {id, name, grade_level, academic_year_id} atau null. Headmaster, Teacher, dan Student: parameter diabaikan (tidak divalidasi), tanpa kedua kunci baru. `GET /students/{id}` tidak berubah.

## 2. Keputusan teknis
1. `premium_sources` memakai `PremiumResolver::attach(..., exposeSources: true)` (query yang sama dengan `is_premium`).
2. `rombel` dihitung satu query per halaman (`StudentService::attachActiveRombels()`).
3. Filter premium = satu predikat SQL di metode baru `PremiumResolver::whereEffectivelyPremium()`; metode lama tidak diubah.
4. Bagian rombel pada predikat memakai `(students.id, students.school_id) IN (...)` yang tidak berkorelasi. Versi awal (`EXISTS` berkorelasi) terukur 166 sampai 293 ms pada 10.000 siswa (sandbox); versi ini 9 sampai 15 ms.

## 3. Dua definisi `rombel` (disengaja)
- Filter `rombel_id`: assignment `active` di rombel itu pada tahun ajaran **mana pun** (pola scope Teacher).
- Field `rombel`: assignment `active` pada tahun ajaran **aktif** sekolah siswa.

Akibatnya, menyaring dengan rombel tahun ajaran lama dapat menghasilkan item dengan `rombel: null`.

## 4. Test (pemetaan AC Board)
| AC | Test |
|---|---|
| 1 filter, AND, role lain | `StudentListSuperAdminTest` (filter_*, seluruh_filter_digabung_dengan_and, role_lain_*) |
| 1 kesetaraan premium | `PremiumListFilterEquivalenceTest` |
| 2 paginasi, total, urutan | `paginasi_urut_id_naik_*`, `filter_school_id_dan_meta_total_*` |
| 3 bentuk item | `item_super_admin_*`, `rombel_null_*`, `detail_siswa_tidak_memuat_kunci_rombel` |
| 4 jumlah query, waktu | `jumlah_query_tetap_*`, `StudentListPerfProbeTest` (`RUN_PERF=1`) |
| 5 422 | `nilai_filter_tidak_valid_ditolak_422` |

Satu asersi lama diubah: `PremiumFieldsTest::daftar_siswa_memuat_field_premium_di_akhir_untuk_semua_role` melarang `premium_sources` pada daftar untuk Super Admin, bertentangan dengan AC (3). Asersi untuk role lain tidak berubah.

## 5. Keterbatasan dan tindak lanjut
- `ILIKE` khusus PostgreSQL.
- `q` belum memakai indeks trigram; pada probe sandbox tidak diperlukan (median di bawah 100 ms).
- Di luar task ini: Tugas FE (FE-ADMIN-001, FE-PREM-005) dan Contract v1.4 (FEAT-DOC-002). Catatan Matrix #9 sudah ada.
