<?php

namespace App\Services\Student;

use App\Services\User\AuditLogService;
use App\Exceptions\ApiException;
use App\Models\Headmaster;
use App\Models\QrToken;
use App\Models\Rombel;
use App\Models\Student;
use App\Models\StudentClassAssignment;
use App\Models\User;
use App\Services\Premium\PremiumResolver;
use App\Services\School\TeacherScopeService;
use App\Services\Upload\UploadService;
use App\Services\User\InitialPasswordHasher;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

// API Contract v1.2 §17, DB Design v1.5 §5.5. Student = permanent identity;
// Teacher operator dalam own active rombel. Reuse TeacherScopeService (School
// domain) & StudentClassAssignmentService — JANGAN duplikasi query scope/assignment
// di sini.

class StudentService
{
    // F-06: foto Student disimpan di disk privat (config/filesystems.php 'private'),
    // tidak pernah di storage publik. Logo School tetap di disk 'public'.
    public const PHOTO_DISK = 'private';

    public function __construct(
        protected UploadService $uploadService,
        protected TeacherScopeService $teacherScope,
        protected StudentClassAssignmentService $assignmentService,
        protected AuditLogService $auditLog,
        protected PremiumResolver $premium,
    ) {}

    protected function currentUser()
    {
        return auth('api')->user();
    }

    protected function headmasterSchoolId($user): ?int
    {
        // F-14 residual: hanya Headmaster AKTIF yang punya scope; selain itu 403 (pola R7).
        return $user->activeHeadmasterSchoolId()
            ?? throw new HttpException(403, 'Profil Headmaster tidak aktif atau tidak ditemukan');
    }

    /**
     * GET /api/v1/students — scope Matrix #9: SA global, HM own school,
     * Teacher own active rombel, Student OWN (tanpa classmates list).
     */
    /**
     * GET /students — dipaginasi (API Contract v1.2 §7: page, per_page default 20,
     * maksimum 100, meta). Scope per role TIDAK berubah, hanya dibungkus paginator.
     * orderBy('id') = urutan deterministik supaya halaman tidak bergeser/ganda
     * (detail teknis, bukan sort baru untuk client).
     */
    public function index(array $params = []): LengthAwarePaginator
    {
        $user = $this->currentUser();

        $query = match ($user->role) {
            // FEAT-ADMIN-001 (DS-07): qrToken di-eager-load untuk qr_regenerated_at (tanpa N+1).
            'super_admin' => Student::with(['school', 'user', 'qrToken']),
            'headmaster'  => Student::with(['school', 'user'])
                                ->where('school_id', $this->headmasterSchoolId($user)),
            'teacher'     => $this->indexQueryForTeacher($user),
            'student'     => Student::with(['school', 'user'])
                                ->where('id', $user->student?->id),
            default       => Student::with(['school', 'user'])->whereRaw('1 = 0'),
        };

        // FEAT-ADMIN-004 (K2): filter khusus Super Admin. Role lain: parameter diabaikan (tidak pernah sampai di sini
        // lewat ListStudentsRequest, dan dijaga lagi oleh pengecekan role).
        if ($user->role === 'super_admin') {
            $this->applySuperAdminFilters($query, $params);
        }

        $paginator = $query->orderBy('id')->paginate(
            (int) ($params['per_page'] ?? 20),
            ['*'],
            'page',
            (int) ($params['page'] ?? 1),
        );

        // FEAT-PREM-001: status premium satu halaman dengan SATU query tambahan (jumlah query tetap, bukan N+1).
        // FEAT-ADMIN-004: untuk Super Admin, nilai mentah per tingkat (premium_sources) ikut dari query yang SAMA.
        $isSuperAdmin = $user->role === 'super_admin';
        $this->premium->attach($paginator->getCollection(), exposeSources: $isSuperAdmin);

        if ($isSuperAdmin) {
            $this->attachActiveRombels($paginator->getCollection());
        }

        return $paginator;
    }

    /**
     * FEAT-ADMIN-004 (K2): filter GET /students untuk Super Admin, digabung dengan AND.
     *  - school_id : siswa di sekolah itu;
     *  - rombel_id : siswa dengan assignment `active` di rombel itu (pola yang sama dengan scope Teacher);
     *  - q         : nama mengandung q (tanpa membedakan huruf besar kecil) ATAU NISN diawali q; karakter khusus LIKE
     *                (% _ \) di-escape supaya dibaca harfiah;
     *  - premium   : active|inactive menurut aturan PremiumResolver (satu predikat SQL, dikunci test kesetaraan).
     */
    protected function applySuperAdminFilters(Builder $query, array $params): void
    {
        if (!empty($params['school_id'])) {
            $query->where('students.school_id', (int) $params['school_id']);
        }

        if (!empty($params['rombel_id'])) {
            $rombelId = (int) $params['rombel_id'];
            $query->whereHas('activeClassAssignment', fn ($q) => $q->where('rombel_id', $rombelId));
        }

        if (isset($params['q']) && $params['q'] !== '') {
            $escaped = addcslashes((string) $params['q'], '%_\\');

            $query->where(function (Builder $w) use ($escaped) {
                $w->whereRaw('students.fullname ILIKE ?', ['%' . $escaped . '%'])
                  ->orWhere('students.nisn', 'like', $escaped . '%');
            });
        }

        if (isset($params['premium']) && in_array($params['premium'], ['active', 'inactive'], true)) {
            $this->premium->whereEffectivelyPremium($query, $params['premium'] === 'active');
        }
    }

    /**
     * FEAT-ADMIN-004 (K2): rombel dari assignment `active` pada Academic Year yang `is_active` di SEKOLAH SISWA
     * (definisi yang sama dengan INTEG-ME-001 dan PremiumResolver), untuk SATU halaman dengan SATU query (tanpa N+1).
     * Dipasang sebagai relasi `activeRombelInfo` (array atau null). Assignment aktif di tahun ajaran yang tidak aktif
     * tidak dihitung. Unik per siswa: uq_sca_one_active_per_student_year dan satu tahun ajaran aktif per sekolah.
     */
    protected function attachActiveRombels(iterable $students): void
    {
        $list = is_array($students) ? $students : iterator_to_array($students, false);

        if ($list === []) {
            return;
        }

        $rows = DB::table('student_class_assignments as sca')
            ->join('students as s', 's.id', '=', 'sca.student_id')
            ->join('academic_years as ay', function ($join) {
                $join->on('ay.id', '=', 'sca.academic_year_id')
                    ->on('ay.school_id', '=', 's.school_id')
                    ->where('ay.is_active', '=', true);
            })
            ->join('rombels as r', 'r.id', '=', 'sca.rombel_id')
            ->whereIn('sca.student_id', array_map(fn (Student $s) => (int) $s->id, $list))
            ->where('sca.status', 'active')
            ->select(['sca.student_id', 'r.id as rombel_id', 'r.name', 'r.grade_level', 'sca.academic_year_id'])
            ->get()
            ->keyBy('student_id');

        foreach ($list as $student) {
            $row = $rows->get($student->id);

            $student->setRelation('activeRombelInfo', $row ? [
                'id'               => (int) $row->rombel_id,
                'name'             => $row->name,
                'grade_level'      => (int) $row->grade_level,
                'academic_year_id' => (int) $row->academic_year_id,
            ] : null);
        }
    }

    protected function indexQueryForTeacher($user): Builder
    {
        $assignment = $this->teacherScope->activeAssignment($user);

        if (!$assignment) {
            // Teacher tanpa active assignment: 200 + daftar kosong (perilaku lama
            // dipertahankan, hanya kini lewat paginator).
            return Student::with(['school', 'user'])->whereRaw('1 = 0');
        }

        // INTEG-QR-001: eager load qrToken (qr_regenerated_at di GET /students, khusus Teacher) -> tanpa N+1.
        return Student::with(['school', 'user', 'qrToken'])
            ->whereHas('activeClassAssignment', fn ($q) => $q->where('rombel_id', $assignment->rombel_id));
    }

    /**
     * GET /api/v1/students/{id} — scope mismatch -> 404 (resource existence
     * leak, API Contract §26), bukan 403.
     */
    public function show(int $id)
    {
        $user = $this->currentUser();
        $student = Student::with(['school', 'user'])->find($id);

        if (!$student) {
            throw new HttpException(404, 'Siswa tidak ditemukan');
        }

        if (!$this->canView($user, $student)) {
            throw new HttpException(404, 'Siswa tidak ditemukan');
        }

        return $student;
    }

    /**
     * GET /students/{id} untuk respons: show() + status premium (FEAT-PREM-001). premium_sources (nilai mentah per
     * tingkat) hanya untuk Super Admin. Terpisah dari show() supaya jalur lain yang memakai show() (foto) tidak
     * menjalankan query premium.
     */
    public function showWithPremium(int $id)
    {
        $student = $this->show($id);

        $this->premium->attach([$student], exposeSources: $this->currentUser()->role === 'super_admin');

        return $student;
    }

    /**
     * F-06: sajikan foto Student dari disk privat. Otorisasi memakai show() yang SAMA
     * dengan GET /students/{id} (Super Admin; Headmaster own school; Teacher own active
     * rombel; Student diri sendiri), termasuk perbaikan scope F-14. Di luar scope = 404
     * (API Contract §26, konvensi GET). Tidak ada fallback ke disk publik.
     */
    public function photo(int $id): StreamedResponse
    {
        $student = $this->show($id);

        if (!$student->photo_path || !Storage::disk(self::PHOTO_DISK)->exists($student->photo_path)) {
            throw new HttpException(404, 'Foto siswa tidak ditemukan');
        }

        return Storage::disk(self::PHOTO_DISK)->response($student->photo_path, null, [
            'Cache-Control'          => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    protected function canView($user, Student $student): bool
    {
        return match ($user->role) {
            'super_admin' => true,
            'headmaster'  => $student->school_id === $this->headmasterSchoolId($user),
            'teacher'     => $this->studentInTeacherActiveRombel($user, $student),
            'student'     => $user->student?->id === $student->id,
            default       => false,
        };
    }

    /**
     * GAP #5-scope (24 Sep 2026): sebelumnya pakai
     * $student->activeClassAssignment?->rombel_id (hasOne tanpa urutan tahun,
     * non-deterministik kalau Student punya >1 assignment aktif lintas Academic
     * Year — DB Design v1.5 §5.9). Diganti EXISTS check via
     * Student::hasActiveAssignmentInRombel() — deterministik, tanpa mengubah
     * skema/constraint. Business rule "own active rombel" TIDAK berubah.
     */
    protected function studentInTeacherActiveRombel($user, Student $student): bool
    {
        $teacherRombelId = $this->teacherScope->activeAssignment($user)?->rombel_id;

        return $teacherRombelId !== null && $student->hasActiveAssignmentInRombel($teacherRombelId);
    }

    /**
     * FEAT-ADMIN-002 (DS-02): scope create/import Student = {school_id, rombel_id, academic_year_id}.
     * Teacher: dari assignment aktifnya (perilaku lama, pesan galat sama). Super Admin: global, diturunkan dari Rombel
     * yang diminta; Rombel harus berada pada Academic Year yang is_active di sekolahnya (DS 2.2), selain itu 422.
     * Dipakai store() dan StudentImportService::assertOwnActiveRombel() supaya satu aturan.
     */
    public function createScope($user, int $rombelId): object
    {
        if ($user->role === 'super_admin') {
            $rombel = Rombel::find($rombelId);

            // K1 (addendum Student Import AON bagian 5): Super Admin, rombel tidak ada atau tahun ajaran tidak aktif = 422.
            if (!$rombel) {
                throw new HttpException(422, 'Rombel tidak ditemukan');
            }

            if (!$rombel->academicYear?->is_active) {
                throw new HttpException(422, 'Rombel tidak berada pada Academic Year aktif sekolahnya');
            }

            return (object) [
                'school_id'        => $rombel->school_id,
                'rombel_id'        => $rombel->id,
                'academic_year_id' => $rombel->academic_year_id,
            ];
        }

        $assignment = $this->teacherScope->activeAssignment($user);

        if (!$assignment) {
            throw new HttpException(403, 'Anda belum memiliki active rombel');
        }

        if ($rombelId !== $assignment->rombel_id) {
            throw new HttpException(403, 'Anda hanya boleh create Student pada own active rombel');
        }

        return $assignment;
    }

    /**
     * POST /api/v1/students — Teacher only, own active rombel (Matrix #7).
     * 1 DB transaction: user + student (+ qr_tokens kalau Student baru) +
     * student_class_assignments. NISN existing (sekolah sama) -> reuse Student,
     * TIDAK membuat identity baru; cross-school -> 403 (Dokumen v4.0 §5.4/§12).
     */
    /**
     * @param bool $deferAudit true = pemanggil (import all-or-nothing) menulis audit sendiri SETELAH commit seluruh
     *                         batch; audit yang gagal di dalam transaksi PostgreSQL membuat transaksi aborted.
     */
    public function store(array $data, bool $deferAudit = false): Student
    {
        $user = $this->currentUser();
        $assignment = $this->createScope($user, (int) $data['rombel_id']);

        $logoFile = $data['photo'] ?? null;
        unset($data['photo']);

        $existing = Student::where('nisn', $data['nisn'])->first();

        // FEAT-ADMIN-002b: aturan pendaftaran (cross_school_nisn, F-53, duplicate/conflict) ada SATU di
        // enrollmentViolation(); preview import memakai fungsi yang sama dengan fakta yang dibaca massal.
        // createAssignment() di dalam transaksi tetap menjadi penjaga terakhir terhadap balapan.
        $violation = $this->enrollmentViolation(
            $assignment,
            $existing !== null,
            $existing?->school_id,
            $existing === null && User::where('username', $data['nisn'])->where('role', '!=', 'student')->exists(),
            $existing
                ? StudentClassAssignment::where('student_id', $existing->id)
                    ->where('academic_year_id', $assignment->academic_year_id)
                    ->where('status', 'active')
                    ->value('rombel_id')
                : null
        );

        if ($violation !== null) {
            throw $this->enrollmentException($violation);
        }

        // DEPLOY-STORAGE-003 (D-38, S-1): foto diunggah DI DALAM transaksi create ini (langkah TERAKHIR, sesudah assignment
        // lolos). Bila S3 gagal, seluruh transaksi (User, Student, QrToken, assignment) ikut rollback, jadi retry tidak
        // kena 409 NISN/assignment. Jalur re-enrollment (Student sudah ada): file lama TIDAK dihapus di dalam transaksi
        // (oldPath null); penghapusan file lama baru dilakukan SETELAH commit, supaya rollback tidak meninggalkan
        // photo_path yang menunjuk file yang sudah terhapus. Jalur update() tidak diubah.
        // $photo berupa objek (handle) karena arrow fn menangkap variabel biasa per nilai: perubahan di dalam transaksi
        // harus terlihat setelah commit.
        $photo = (object) ['old' => null, 'new' => null];

        $student = $this->guardStaffUsernameRace($data['nisn'], fn () => DB::transaction(function () use ($data, $assignment, $existing, $logoFile, $photo) {
            if ($existing) {
                // Reuse — identity permanent, field administratif TIDAK ditimpa
                // diam-diam (mencegah data loss dari kesamaan NISN yang tidak
                // disengaja saat re-import/re-create).
                $student = $existing;
            } else {
                $newUser = User::create([
                    'role'     => 'student',
                    'username' => $data['nisn'],
                    // F-55: password awal = NISN (guessable by design) -> round rendah, di-hash eksplisit SEKALI di sini;
                    // cast 'hashed' (User) menerima hash yang cost-nya <= round konfigurasi dan tidak meng-hash ulang.
                    // Satu titik untuk create biasa DAN import (StudentImportService memanggil store()).
                    'password' => InitialPasswordHasher::make($data['nisn']),
                ]);

                $student = Student::create([
                    'user_id'   => $newUser->id,
                    'school_id' => $assignment->school_id,
                    'fullname'  => $data['name'],
                    'nisn'      => $data['nisn'],
                    'gender'    => $data['gender'],
                    'poin'      => 0,
                    'status'    => 'active',
                ]);

                // QR token SYSTEM-generated saat create (DB Design v1.5 §5.15).
                // Raw token TIDAK di-expose di response ini (NOTE-04) — hanya
                // hash yang disimpan; raw token didapat lewat regenerate (QR-001).
                // DEPLOY-IMPORT-001 (D-36): placeholder acak (UUID) di-hash round rendah via RandomSecretHasher.
                QrToken::create([
                    'student_id' => $student->id,
                    'token_hash' => RandomSecretHasher::make((string) Str::uuid()),
                ]);
            }

            // student_class_assignments — method reusable STUDENT-ASSIGNMENT-001.
            // 409 duplicate_assignment/assignment_conflict ditegakkan di sana;
            // exception di sini otomatis rollback seluruh transaksi (termasuk
            // User+Student+QrToken yang baru dibuat kalau ini Student baru).
            $this->assignmentService->createAssignment(
                $student->id,
                $assignment->rombel_id,
                $assignment->academic_year_id,
            );

            if ($logoFile instanceof UploadedFile) {
                $photo->old = $student->photo_path;

                try {
                    $photo->new = $this->uploadService->upload($logoFile, 'students', $student->id, null, self::PHOTO_DISK);
                    $student->update(['photo_path' => $photo->new]);
                } catch (Throwable $e) {
                    // Kompensasi hanya untuk Student BARU: file itu milik transaksi ini. Pada re-enrollment file bisa saja
                    // sudah menimpa foto lama di path yang sama, jadi tidak dihapus (orphan lebih aman daripada hilang).
                    if (!$existing && $photo->new !== null) {
                        try {
                            $this->uploadService->delete($photo->new, self::PHOTO_DISK);
                        } catch (Throwable) {
                            // kompensasi best-effort; exception asli yang dilempar ulang.
                        }
                    }

                    throw $e;
                }
            }

            return $student;
        }));

        if ($logoFile instanceof UploadedFile) {
            // Sesudah COMMIT: hapus file lama di disk foto bila path-nya berbeda dari yang baru (path sama sudah
            // tertimpa put()); upload() sebelumnya melakukan ini sendiri lewat $oldPath.
            if ($photo->old && $photo->old !== $photo->new) {
                $this->uploadService->delete($photo->old, self::PHOTO_DISK);
            }

            // F-06: sisa foto lama di disk publik (sebelum relokasi) ikut dihapus setelah
            // upload baru sukses, supaya tidak ada salinan publik yang tertinggal.
            $this->uploadService->delete($photo->old, 'public');
        }

        // FEAT-ADMIN-002 (keputusan pemilik A): hanya aksi Super Admin diaudit (`student_create`); Teacher tidak berubah.
        if ($user->role === 'super_admin' && !$deferAudit) {
            $this->auditLog->record($user, 'student_create', $student->user);
        }

        return $student->fresh()->load(['school', 'user']);
    }

    /**
     * FEAT-ADMIN-002b: SATU sumber aturan pendaftaran Student ke rombel (store() dan preview import). Fungsi murni:
     * tanpa query dan tanpa efek samping; fakta dibaca pemanggil (satu baris di store(), massal di preview).
     *
     * Urutan sama dengan store() sebelumnya: cross_school_nisn, lalu F-53 (hanya NISN yang belum ada sebagai Student),
     * lalu duplicate_assignment / assignment_conflict (hanya NISN yang sudah ada).
     *
     * @param object   $scope              {school_id, rombel_id, academic_year_id} dari createScope()
     * @param bool     $exists             sudah ada Student ber-NISN ini
     * @param int|null $existingSchoolId   sekolah Student yang sudah ada
     * @param bool     $staffUsernameTaken NISN sama dengan users.username non-Student (hanya relevan bila !$exists)
     * @param int|null $activeRombelId     rombel assignment active Student itu pada tahun ajaran scope, atau null
     * @return array{code:string,status:int,message:string,field:?string}|null null bila lolos
     */
    public function enrollmentViolation(object $scope, bool $exists, ?int $existingSchoolId, bool $staffUsernameTaken, ?int $activeRombelId): ?array
    {
        if ($exists && $existingSchoolId !== $scope->school_id) {
            return ['code' => 'cross_school_nisn', 'status' => 403, 'message' => 'NISN sudah terdaftar di sekolah lain', 'field' => null];
        }

        // F-53: NISN Student BARU tidak boleh sama dengan username akun non-Student (SA/Headmaster/Teacher). NISN yang
        // sama dengan NISN Student lain (re-enrollment) bukan collision.
        if (!$exists && $staffUsernameTaken) {
            return [
                'code'    => 'nisn_conflicts_with_staff_username',
                'status'  => 422,
                'message' => 'NISN sama dengan username akun staf (Super Admin/Kepala Sekolah/Guru) sehingga tidak dapat dipakai',
                'field'   => 'nisn',
            ];
        }

        if ($exists && $activeRombelId !== null) {
            return $activeRombelId === $scope->rombel_id
                ? ['code' => 'duplicate_assignment', 'status' => 409, 'message' => 'Student sudah punya assignment aktif pada rombel yang sama di tahun ajaran ini', 'field' => null]
                : ['code' => 'assignment_conflict', 'status' => 409, 'message' => 'Student sudah punya assignment aktif pada rombel lain di tahun ajaran ini', 'field' => null];
        }

        return null;
    }

    /** Pelanggaran dari enrollmentViolation() menjadi ApiException (bentuk galat store() sebelumnya tidak berubah). */
    public function enrollmentException(array $violation): ApiException
    {
        $details = $violation['field'] === null
            ? []
            : [['field' => $violation['field'], 'reason' => $violation['code'], 'message' => $violation['message']]];

        return new ApiException($violation['code'], $violation['status'], $violation['message'], $details);
    }

    /**
     * F-53: collision NISN vs username role LAIN. users.username = NISN untuk Student, dan username unik
     * lintas role, jadi NISN yang sama dengan username SA/Headmaster/Teacher tidak bisa dipakai. Ini LOGIC,
     * bukan constraint: NISN yang sama dengan NISN Student lain sah (reuse) dan tidak boleh ikut ditolak,
     * jadi query hanya melihat baris yang role-nya BUKAN 'student'. 422 (business validation), bukan 500.
     */
    protected function assertNisnNotStaffUsername(string $nisn): void
    {
        // Pesan dan kode berasal dari enrollmentViolation() (satu sumber); scope kosong karena hanya aturan F-53 yang relevan.
        $violation = $this->enrollmentViolation(
            (object) ['school_id' => 0, 'rombel_id' => 0, 'academic_year_id' => 0],
            false,
            null,
            User::where('username', $nisn)->where('role', '!=', 'student')->exists(),
            null
        );

        if ($violation !== null) {
            throw $this->enrollmentException($violation);
        }
    }

    /**
     * F-53 (jaring pengaman race, bukan pengganti validasi di atas): pre-check bukan atomik dengan insert,
     * jadi akun staf yang dibuat di antara cek dan INSERT tetap menabrak constraint users.username yang SUDAH
     * ada (bukan constraint baru; NISN tetap tidak unique global). Pelanggaran itu hanya diterjemahkan jadi
     * 422 bila penyebabnya memang akun non-Student; penyebab lain (mis. dua Student baru ber-NISN sama
     * bersamaan) dilempar ulang apa adanya, tidak salah dilabeli sebagai bentrok dengan staf.
     */
    protected function guardStaffUsernameRace(string $nisn, Closure $callback)
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException $e) {
            $this->assertNisnNotStaffUsername($nisn);

            throw $e;
        }
    }

    /**
     * PATCH /api/v1/students/{id} — Teacher only, Student dalam own active
     * rombel. Hanya field administratif (protected field ditolak di Request).
     */
    public function update(int $id, array $data)
    {
        $user = $this->currentUser();
        $student = Student::find($id);

        if (!$student) {
            throw new HttpException(404, 'Siswa tidak ditemukan');
        }

        // GAP #5-scope (24 Sep 2026) — lihat studentInTeacherActiveRombel() di atas;
        // sama-sama diganti EXISTS check, bukan fetch-satu-baris-lalu-compare.
        $assignment = $this->teacherScope->activeAssignment($user);

        if (!$assignment || !$student->hasActiveAssignmentInRombel($assignment->rombel_id)) {
            throw new HttpException(403, 'Anda hanya boleh mengubah Student pada own active rombel');
        }

        $logoFile = $data['photo'] ?? null;
        unset($data['photo']);

        if (array_key_exists('name', $data)) {
            $data['fullname'] = $data['name'];
            unset($data['name']);
        }

        if (!empty($data)) {
            $student->update($data);
        }

        if ($logoFile instanceof UploadedFile) {
            $oldPhotoPath = $student->photo_path;
            $path = $this->uploadService->upload($logoFile, 'students', $student->id, $oldPhotoPath, self::PHOTO_DISK);
            $student->update(['photo_path' => $path]);

            // F-06: sisa foto lama di disk publik (sebelum relokasi) ikut dihapus setelah
            // upload baru sukses, supaya tidak ada salinan publik yang tertinggal.
            $this->uploadService->delete($oldPhotoPath, 'public');
        }

        return $student->fresh()->load(['school', 'user']);
    }

    public function resetPassword(int $id, array $data): Student
    {
        $user = $this->currentUser();
        $student = Student::find($id);

        if (!$student) {
            throw new HttpException(404, 'Siswa tidak ditemukan');
        }

        if (!$this->studentInTeacherActiveRombel($user, $student)) {
            throw new HttpException(403, 'Student ini di luar own active rombel Anda');
        }

        $student->user->update(['password' => $data['new_password']]);

        $this->auditLog->record($user, 'password_reset', $student->user);

        return $student->load(['school', 'user']);
    }
}
