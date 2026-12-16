<?php

/*
 * FEAT-INTEG-001: akun uji untuk BE UJI (data uji saja). BUKAN seeder produksi dan tidak dipanggil DatabaseSeeder.
 * Jalankan manual dari komputer pengembang terhadap database uji (Git Bash):
 *   AKUN_UJI=ya AKUN_UJI_PASSWORD='...' php scripts/buat-akun-uji.php
 * Koneksi bawaan `pgsql_direct` (session pooler 5432); ganti dengan AKUN_UJI_CONNECTION bila perlu.
 *
 * Aman dijalankan ulang: akun yang sudah ada TIDAK diubah passwordnya; tanggal premium disegarkan (+1 tahun);
 * kecamatan dan kabupaten dua sekolah uji disegarkan ke nilai di skrip ini.
 * AKUN_UJI_RESET_QR=ya menghapus baris qr_tokens tiga siswa rombel "Uji Kartu QR" supaya kartu sekelas dapat
 * dibuat lagi (kartu sekelas hanya memproses siswa yang belum pernah punya QR).
 * Password tidak pernah ditulis di berkas atau dicetak.
 */

use App\Models\AcademicYear;
use App\Models\Headmaster;
use App\Models\Rombel;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassAssignment;
use App\Models\Teacher;
use App\Models\TeacherClassAssignment;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function berhenti(string $pesan): never
{
    fwrite(STDERR, "BERHENTI: {$pesan}\n");
    exit(1);
}

if (getenv('AKUN_UJI') !== 'ya') {
    berhenti('set AKUN_UJI=ya (penegasan bahwa database tujuan adalah database UJI).');
}

$password = (string) getenv('AKUN_UJI_PASSWORD');

if (strlen($password) < 12) {
    berhenti('AKUN_UJI_PASSWORD wajib diisi, minimal 12 karakter.');
}

$koneksi = getenv('AKUN_UJI_CONNECTION') ?: 'pgsql_direct';
config(['database.default' => $koneksi]);
DB::purge($koneksi);

echo 'Database tujuan: ' . DB::connection()->getConfig('host') . ' / ' . DB::connection()->getDatabaseName() . "\n";

$akun = static function (string $username, string $role) use ($password): User {
    $user = User::where('username', $username)->first();

    if ($user && $user->role !== $role) {
        berhenti("username {$username} sudah dipakai akun ber-role {$user->role}; tidak ada yang diubah.");
    }

    return $user ?? User::create(['username' => $username, 'role' => $role, 'password' => $password]);
};

$daftar = [];

DB::transaction(function () use ($akun, &$daftar) {
    $sekolah = static function (string $nama, ?string $kecamatan, ?string $kabupaten): array {
        $school = School::firstOrCreate(['name' => $nama], ['kecamatan' => $kecamatan, 'kabupaten' => $kabupaten]);

        if ($school->kecamatan !== $kecamatan || $school->kabupaten !== $kabupaten) {
            $school->update(['kecamatan' => $kecamatan, 'kabupaten' => $kabupaten]);
        }
        $year = AcademicYear::where('school_id', $school->id)->where('is_active', true)->first()
            ?? AcademicYear::create([
                'school_id' => $school->id, 'name' => '2026/2027',
                'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true,
            ]);

        return [$school, $year];
    };
    $rombel = static fn (School $s, AcademicYear $y, string $nama): Rombel => Rombel::firstOrCreate(
        ['school_id' => $s->id, 'academic_year_id' => $y->id, 'name' => $nama],
        ['grade_level' => 5],
    );
    $premium = static function (string $tabel, int $id, bool $aktif): void {
        DB::table($tabel)->where('id', $id)->update([
            'premium_until' => $aktif ? now('UTC')->addYear()->format('Y-m-d H:i:s') : null,
        ]);
    };

    [$sekolahA, $tahunA] = $sekolah('SD Uji Akun A', 'Pangalengan', 'Kabupaten Bandung Barat');
    [$sekolahB, $tahunB] = $sekolah('SD Uji Akun B', null, null);
    $a1 = $rombel($sekolahA, $tahunA, 'Uji Biasa');
    $a2 = $rombel($sekolahA, $tahunA, 'Uji Rombel Premium');
    $b1 = $rombel($sekolahB, $tahunB, 'Uji Sekolah Premium');
    $a3 = $rombel($sekolahA, $tahunA, 'Uji Kartu QR');

    $premium('schools', $sekolahA->id, false);
    $premium('schools', $sekolahB->id, true);
    $premium('rombels', $a1->id, false);
    $premium('rombels', $a2->id, true);
    $premium('rombels', $b1->id, false);
    $premium('rombels', $a3->id, false);

    $akun('uji_superadmin', 'super_admin');
    $daftar[] = ['super_admin', 'uji_superadmin', '-', '-'];

    foreach ([['999900000000000001', $sekolahA], ['999900000000000002', $sekolahB]] as [$nip, $school]) {
        $user = $akun($nip, 'headmaster');
        Headmaster::firstOrCreate(['user_id' => $user->id], [
            'school_id' => $school->id, 'fullname' => "Kepala Sekolah Uji {$school->name}",
            'nip' => $nip, 'gender' => 'perempuan', 'status' => 'active',
        ]);
        $daftar[] = ['headmaster', $nip, $school->name, '-'];
    }

    foreach ([['999900000000000011', $a1], ['999900000000000012', $a2], ['999900000000000013', $b1], ['999900000000000014', $a3]] as [$nip, $kelas]) {
        $user = $akun($nip, 'teacher');
        $teacher = Teacher::firstOrCreate(['user_id' => $user->id], [
            'school_id' => $kelas->school_id, 'fullname' => "Guru Uji {$kelas->name}",
            'nip' => $nip, 'gender' => 'laki-laki', 'status' => 'active',
        ]);
        TeacherClassAssignment::firstOrCreate(
            ['teacher_id' => $teacher->id, 'academic_year_id' => $kelas->academic_year_id, 'is_active' => true],
            ['school_id' => $kelas->school_id, 'rombel_id' => $kelas->id],
        );
        $daftar[] = ['teacher', $nip, $kelas->name, '-'];
    }

    $siswa = [
        ['9999000001', 'Siswa Premium Perorangan', $a1, true, 'ya (siswa)'],
        ['9999000002', 'Siswa Tanpa Premium', $a1, false, 'tidak'],
        ['9999000003', 'Siswa Premium Rombel', $a2, false, 'ya (rombel)'],
        ['9999000004', 'Siswa Premium Sekolah', $b1, false, 'ya (sekolah)'],
        ['9999000011', 'Siswa Kartu QR 1', $a3, false, 'tidak (belum punya QR)'],
        ['9999000012', 'Siswa Kartu QR 2', $a3, false, 'tidak (belum punya QR)'],
        ['9999000013', 'Siswa Kartu QR 3', $a3, false, 'tidak (belum punya QR)'],
    ];
    $siswaKartuQr = [];

    foreach ($siswa as [$nisn, $nama, $kelas, $premiumSiswa, $harapan]) {
        $user = $akun($nisn, 'student');
        $student = Student::firstOrCreate(['user_id' => $user->id], [
            'school_id' => $kelas->school_id, 'fullname' => $nama, 'nisn' => $nisn,
            'gender' => 'laki-laki', 'poin' => 0, 'status' => 'active',
        ]);
        StudentClassAssignment::firstOrCreate(
            ['student_id' => $student->id, 'academic_year_id' => $kelas->academic_year_id, 'status' => 'active'],
            ['school_id' => $kelas->school_id, 'rombel_id' => $kelas->id],
        );
        $premium('students', $student->id, $premiumSiswa);

        if ($kelas->id === $a3->id) {
            $siswaKartuQr[] = $student->id;
        }
        $daftar[] = ['student', $nisn, $kelas->name, $harapan];
    }

    // Siswa rombel "Uji Kartu QR" belum pernah punya QR (skrip tidak membuat baris qr_tokens).
    if (getenv('AKUN_UJI_RESET_QR') === 'ya') {
        DB::table('qr_tokens')->whereIn('student_id', $siswaKartuQr)->delete();
        echo "QR tiga siswa rombel Uji Kartu QR direset.\n";
    }
});

echo sprintf("%-12s %-20s %-22s %s\n", 'role', 'username', 'sekolah/rombel', 'premium');

foreach ($daftar as $d) {
    echo sprintf("%-12s %-20s %-22s %s\n", ...$d);
}

echo "Selesai. Password = nilai AKUN_UJI_PASSWORD (hanya berlaku untuk akun yang BARU dibuat).\n";
