#!/usr/bin/env python3
"""FEAT-TEST-001B (TEST-003B): pembuat berkas import .xlsx untuk koleksi Postman TEST-003B.

Pakai:  python3 gen_test003b_import_files.py --run 161226 --out TEST-003B-files
Butuh:  pip install openpyxl

NISN/NIP di berkas dibuat dari --run (6 digit). Setiap NISN/NIP yang LOLOS menjadi data permanen di database
uji, jadi untuk setiap putaran uji baru pakai --run yang BELUM pernah dipakai, lalu isi variabel koleksi
`file_run` dengan angka yang sama. Berkas yang dilampirkan di repo memakai --run 161226.

Header Student: Nama Lengkap, NISN, Gender. Header guru: Nama Lengkap, NIP, Gender. Semua sel teks (string).
Tidak ada rahasia, token, atau password di berkas.
"""
import argparse
import datetime
import json
import os

from openpyxl import Workbook

FIXED = datetime.datetime(2026, 12, 16, 0, 0, 0)  # supaya keluaran deterministik


def sheet(path, header, rows):
    wb = Workbook()
    wb.properties.creator = "TEST-003B"
    wb.properties.created = FIXED
    wb.properties.modified = FIXED
    ws = wb.active
    ws.title = "Sheet1"
    ws.append(header)
    for r in rows:
        ws.append(list(r))
    wb.save(path)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--run", default="161226", help="6 digit, unik per putaran uji")
    ap.add_argument("--out", default="TEST-003B-files")
    ap.add_argument("--nisn-sekolah-lain", default="9999000004", help="siswa sekolah B (INTEG-001 bagian 5)")
    ap.add_argument("--nisn-rombel-lain", default="9999000002", help="siswa sekolah A di rombel Uji Biasa")
    ap.add_argument("--username-staf", default="999900000000000011", help="username guru uji (bentrok NISN-staf)")
    a = ap.parse_args()
    if not (a.run.isdigit() and len(a.run) == 6):
        raise SystemExit("--run harus 6 digit")
    os.makedirs(a.out, exist_ok=True)
    H = ["Nama Lengkap", "NISN", "Gender"]
    manifest = {"run": a.run, "files": {}}

    def nisn(s, block, i):
        return f"{s}{a.run}{block}{i:03d}"  # 1 + 6 + 1 + 3 = 11 digit

    def nm(s, block, i):
        return f"Siswa Uji {s}{a.run}-{block}{i:03d}"

    def put(name, header, rows, note):
        sheet(os.path.join(a.out, name), header, rows)
        manifest["files"][name] = {"baris_data": len(rows), "catatan": note}

    for s, label in (("7", "g"), ("8", "s")):  # g = Teacher (guru), s = Super Admin
        v = lambda block, i: (nm(s, block, i), nisn(s, block, i), "laki-laki")
        put(f"{label}_01_valid_3.xlsx", H, [v(1, i) for i in (1, 2, 3)], "3 baris valid")
        put(f"{label}_02_satu_per_jenis.xlsx", H, [
            v(2, 1),                                                           # baris 2 valid (tidak boleh tersimpan)
            ("", nisn(s, 2, 2), "laki-laki"),                                  # 3 nama kosong -> validation_failed (name)
            (nm(s, 2, 3), nisn(s, 2, 3), "lainnya"),                           # 4 gender salah -> validation_failed (gender)
            (nm(s, 2, 4), a.nisn_sekolah_lain, "laki-laki"),                   # 5 cross_school_nisn
            (nm(s, 2, 5), a.username_staf, "laki-laki"),                       # 6 nisn_conflicts_with_staff_username
            (nm(s, 2, 6), a.nisn_rombel_lain, "laki-laki"),                    # 7 assignment_conflict
            (nm(s, 2, 7), nisn(s, 1, 1), "laki-laki"),                         # 8 duplicate_assignment (NISN dari _01 yang sudah commit)
            (nm(s, 2, 8), nisn(s, 2, 1), "laki-laki"),                         # 9 NISN kembar dalam file -> duplicate_assignment
        ], "baris 2 valid; 3,4 struktural; 5 cross_school_nisn; 6 staf; 7 assignment_conflict; 8 duplicate_assignment (butuh _01 sudah commit); 9 kembar dalam file")
        put(f"{label}_03_banyak_salah.xlsx", H, [
            v(3, 1),                                    # 2 valid
            ("", nisn(s, 3, 90), "laki-laki"),          # 3 salah
            v(3, 2),                                    # 4 valid
            ("", nisn(s, 3, 91), "perempuan"),          # 5 salah
            (nm(s, 3, 92), nisn(s, 3, 92), "x"),        # 6 salah
            v(3, 3),                                    # 7 valid
            (nm(s, 3, 93), a.username_staf, "laki-laki"),  # 8 salah (staf)
            ("", nisn(s, 3, 94), "laki-laki"),          # 9 salah
            v(3, 4),                                    # 10 valid
            (nm(s, 3, 95), nisn(s, 3, 95), ""),         # 11 salah (gender kosong)
            v(3, 5),                                    # 12 valid
        ], "11 baris: 5 valid (baris 2,4,7,10,12), 6 salah (baris 3,5,6,8,9,11)")
        put(f"{label}_04_seratus_valid.xlsx", H, [v(4, i) for i in range(1, 101)], "tepat 100 baris valid (I16, I17)")
        put(f"{label}_05_seratus_satu.xlsx", H, [v(5, i) for i in range(1, 102)], "101 baris valid (I17, harus 422)")
        rows = [v(6, i) for i in range(1, 100)] + [(nm(s, 6, 100), a.username_staf, "laki-laki")]
        put(f"{label}_06_seratus_satu_salah.xlsx", H, rows, "100 baris: 99 valid, baris terakhir (nomor 101) bentrok staf (rollback terburuk, I16)")
        put(f"{label}_07_race.xlsx", H, [v(7, i) for i in (1, 2, 3)], "3 baris valid untuk I6 (data berubah antara preview dan commit)")

    put("header_salah.xlsx", ["Nama", "NISN", "Gender"], [("Contoh", "1", "laki-laki")], "header tanpa 'Nama Lengkap' -> 422 import_header_invalid")

    G = ["Nama Lengkap", "NIP", "Gender"]
    nip = lambda i: f"55{a.run}{i:03d}"
    put("guru_01_partial.xlsx", G, [
        (f"Guru Uji {a.run} 1", nip(1), "laki-laki"),    # 2 valid
        (f"Guru Uji {a.run} 2", nip(2), "x"),            # 3 gender salah
        (f"Guru Uji {a.run} 3", nip(3), "perempuan"),    # 4 valid
        (f"Guru Uji {a.run} 4", nip(1), "laki-laki"),    # 5 NIP kembar dalam file -> duplicate_in_file
    ], "import guru tetap partial: 2 sukses (baris 2,4), 2 ditolak (baris 3,5)")
    put("guru_02_seratus_satu.xlsx", G, [(f"Guru Uji {a.run} {i}", nip(100 + i), "laki-laki") for i in range(1, 102)], "101 baris guru -> 422")

    with open(os.path.join(a.out, "manifest.json"), "w") as f:
        json.dump(manifest, f, indent=1, ensure_ascii=False)
        f.write("\n")
    print(f"{len(manifest['files'])} berkas di {a.out} (run {a.run})")


if __name__ == "__main__":
    main()
