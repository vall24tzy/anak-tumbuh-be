<?php

namespace App\Services\Student;

use App\Exceptions\ApiException;
use App\Models\Student;
use App\Models\StudentClassAssignment;
use App\Models\User;
use App\Services\Import\ImportService;
use App\Services\School\TeacherScopeService;
use App\Services\User\AuditLogService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

// IMPORT-001 — API Contract v1.2 §18/§28, Dokumen v4.0 §6.2. Teacher-only,
// own active rombel. rombel_id adalah parameter REQUEST-LEVEL (sama untuk
// SELURUH baris file, bukan per-baris) — Teacher cuma punya 1 active rombel
// per Academic Year (TEACHER-ASSIGNMENT-001), jadi tidak ada "resolve rombel
// per baris dari nama Excel"; template juga TIDAK punya kolom Rombel.
//
// NISN existing (sekolah sama) di-REUSE (bukan skip/failed) — dicapai dengan
// REUSE StudentService::store() APA ADANYA (tidak dimodifikasi sama sekali)
// sebagai rowProcessor, supaya business rule Create Student (NISN reuse,
// cross-school reject, DB transaction per-baris, QrToken, assignment) hanya
// ADA SATU implementasi — bukan diduplikasi di sini.

class StudentImportService
{
    public function __construct(
        protected StudentService $studentService,
        protected TeacherScopeService $teacherScope,
    ) {}

    protected function currentUser()
    {
        return auth('api')->user();
    }

    /**
     * Template Import Siswa (FINAL): Nama Lengkap, NISN, Gender saja.
     * TIDAK ADA Classroom/Grade Level/Email — grade_level kini murni dari
     * rombels.grade_level (Master Rombel), bukan input per-Student.
     */
    protected function buildImporter(): ImportService
    {
        return new ImportService(
            columnMap: [
                'nama_lengkap' => 'name',
                'nisn'         => 'nisn',
                'gender'       => 'gender',
            ],
            rules: [
                'name' => ['required', 'string', 'max:150'],
                // TIDAK ADA 'unique:students,nisn' — NISN existing (sekolah
                // sama) di-REUSE, bukan direjek di level validasi (Dokumen
                // v4.0 §12: "Import selalu reject existing NISN" = REMOVE).
                'nisn'   => ['required', 'string', 'max:20'],
                'gender' => ['required', 'in:laki-laki,perempuan'],
            ],
        );
    }

    /**
     * Bungkus exception dari StudentService::store() jadi RuntimeException
     * berisi JSON {code, field, message} — supaya lolos lewat catch generik
     * ImportService::generate() (yang cuma ambil ->getMessage()) dan bisa
     * dibongkar lagi di normalizeErrors(), TANPA mengubah ImportService.php
     * sama sekali (tetap generik untuk IMPORT-002 nanti).
     */
    protected function processRow(array $row, int $rombelId)
    {
        $row['rombel_id'] = $rombelId;

        try {
            // FEAT-ADMIN-002: audit Super Admin ditunda sampai batch commit (lihat commit()).
            return $this->studentService->store($row, true);
        } catch (ApiException $e) {
            // F-53: error yang menyebut field (details[0].field, mis. nisn_conflicts_with_staff_username)
            // dilaporkan per-baris dengan field itu; yang tidak punya details tetap field null seperti sebelumnya.
            throw new \RuntimeException(json_encode([
                'code'    => $e->errorCode(),
                'field'   => $e->details()[0]['field'] ?? null,
                'message' => $e->getMessage(),
            ]));
        } catch (HttpException $e) {
            // Secara desain seharusnya tidak pernah kena di alur normal —
            // rombel_id sudah divalidasi SEKALI lewat assertOwnActiveRombel()
            // sebelum loop dimulai. Safety net saja.
            throw new \RuntimeException(json_encode([
                'code'    => 'student_create_rejected',
                'field'   => null,
                'message' => $e->getMessage(),
            ]));
        }
    }

    /**
     * Validasi SEKALI di awal (bukan per-baris) — rombel_id request wajib
     * sama dengan own active rombel Teacher. Kalau tidak, TOLAK SELURUH
     * request (403) sebelum satu baris pun diproses — API Contract v1.2 §18:
     * "403 — Teacher mencoba import ke rombel yang bukan own active rombel".
     * Dipanggil ulang di commit() (bukan cuma di controller preview) supaya
     * revalidasi server-side tidak bergantung pada urutan panggilan caller.
     */
    public function assertOwnActiveRombel(int $rombelId): object
    {
        // K1 (FEAT-ADMIN-002b): satu aturan scope untuk POST /students, preview, dan commit: StudentService::createScope().
        // Teacher: rombel di luar kewenangan atau bukan aktif = 403. Super Admin: rombel tidak ada atau tahun ajaran
        // tidak aktif = 422 validation_failed.
        return $this->studentService->createScope($this->currentUser(), $rombelId);
    }

    public function countRows($file): int
    {
        return count($this->buildImporter()->parseRows($file));
    }

    /**
     * Preview (FEAT-ADMIN-002b, keputusan pemilik 12 Des 2026): validasi struktural DAN seluruh aturan bisnis commit,
     * READ-ONLY (tanpa insert, tanpa hash password, tanpa audit). Aturannya diambil dari StudentService::enrollmentViolation()
     * (satu sumber dengan store()/commit) dengan fakta yang dibaca MASSAL: jumlah query tetap, tidak tumbuh per baris.
     * Kesalahan dilaporkan dengan bentuk dan kode yang SAMA dengan commit (melalui normalizeErrors()). Commit tetap
     * mengulang validasi di dalam transaksi, jadi preview yang lolos tidak menjamin commit lolos (balapan data).
     *
     * Field lama tetap (total_rows, valid_count, invalid_count, invalid_rows, sample_valid); ditambah errors[] dan can_commit.
     */
    public function preview($file, int $rombelId): array
    {
        $scope = $this->assertOwnActiveRombel($rombelId);

        $importer = $this->buildImporter();
        $validated = $importer->validate($file);
        $summary = $importer->summarize($validated);

        // F-38 (batas baris): sama dengan commit; preview tidak boleh lebih longgar.
        if ($summary['total_rows'] > ImportService::MAX_ROWS) {
            throw new HttpException(422, 'File melebihi batas maksimal ' . ImportService::MAX_ROWS . ' baris');
        }

        $failed = array_merge($validated['invalid'], $this->businessFailures($validated['valid'], $scope));
        usort($failed, fn ($a, $b) => $a['row'] <=> $b['row']);

        $errors = $this->normalizeErrors($failed);

        return $summary + ['errors' => $errors, 'can_commit' => $errors === []];
    }

    /**
     * Aturan bisnis commit untuk baris yang lolos validasi struktural, tanpa menulis apa pun. Tiga query massal
     * (Student per NISN, assignment aktif pada tahun ajaran scope, akun non-Student bernama NISN).
     * NISN yang sama pada beberapa baris: baris pertama yang lolos "mendaftarkan" siswa itu pada rombel scope, jadi baris
     * berikutnya menjadi duplicate_assignment, persis seperti commit (baris pertama sudah tersimpan di transaksi yang
     * sama). Baris pertama yang gagal tidak mendaftarkan siapa pun, jadi baris berikutnya dinilai ulang dari keadaan awal.
     *
     * @return array<int, array{row:int, errors:array}> format internal yang sama dengan kegagalan baris pada commit
     */
    protected function businessFailures(array $validRows, object $scope): array
    {
        if ($validRows === []) {
            return [];
        }

        $nisns = array_values(array_unique(array_map(fn ($r) => (string) $r['data']['nisn'], $validRows)));

        // Student::first() pada store() tanpa urutan; di sini Student dengan id terkecil per NISN.
        $students = Student::whereIn('nisn', $nisns)->orderBy('id')->get()->unique('nisn')->keyBy('nisn');

        $activeRombel = $students->isEmpty() ? collect() : StudentClassAssignment::whereIn('student_id', $students->pluck('id'))
            ->where('academic_year_id', $scope->academic_year_id)
            ->where('status', 'active')
            ->pluck('rombel_id', 'student_id');

        $newNisns = array_values(array_diff($nisns, $students->keys()->all()));
        $staffTaken = $newNisns === [] ? collect() : User::whereIn('username', $newNisns)
            ->where('role', '!=', 'student')
            ->pluck('username')
            ->flip();

        $enrolledInFile = []; // NISN yang sudah "didaftarkan" oleh baris sebelumnya yang lolos
        $failures = [];

        foreach ($validRows as $row) {
            $nisn = (string) $row['data']['nisn'];

            if (isset($enrolledInFile[$nisn])) {
                $violation = $this->studentService->enrollmentViolation($scope, true, $scope->school_id, false, $scope->rombel_id);
            } else {
                $existing = $students->get($nisn);

                $violation = $this->studentService->enrollmentViolation(
                    $scope,
                    $existing !== null,
                    $existing?->school_id,
                    $existing === null && $staffTaken->has($nisn),
                    $existing ? ($activeRombel[$existing->id] ?? null) : null
                );
            }

            if ($violation === null) {
                $enrolledInFile[$nisn] = true;

                continue;
            }

            $failures[] = [
                'row'    => $row['row'],
                'errors' => ['general' => [json_encode([
                    'code'    => $violation['code'],
                    'field'   => $violation['field'],
                    'message' => $violation['message'],
                ])]],
            ];
        }

        return $failures;
    }

    /**
     * Commit ALL-OR-NOTHING (FEAT-ADMIN-002, keputusan pemilik; berlaku Teacher dan Super Admin): bila ada SATU
     * baris tidak valid (struktural atau aturan bisnis), TIDAK ADA siswa yang tersimpan. Semua baris tetap diperiksa
     * supaya seluruh kesalahan dilaporkan sekaligus (row, field, code, message); perubahan database dibungkus satu
     * transaksi luar yang di-rollback bila ada kesalahan atau exception. store() per baris memakai transaksi bersarang
     * (savepoint), jadi baris gagal tidak membuat transaksi luar aborted.
     * Revalidasi otorisasi + aturan bisnis tetap lewat StudentService::store() tiap baris (API Contract §18/§28).
     * Hasil: bentuk respons lama + `committed`. Ditolak: successful_rows = 0, rejected_rows = jumlah baris bermasalah.
     */
    public function commit($file, int $rombelId): array
    {
        $this->assertOwnActiveRombel($rombelId);

        $validated = $this->buildImporter()->validate($file);
        $total = count($validated['valid']) + count($validated['invalid']);
        $failed = $validated['invalid'];
        $created = [];

        DB::beginTransaction();

        try {
            foreach ($validated['valid'] as $row) {
                try {
                    $created[] = $this->processRow($row['data'], $rombelId);
                } catch (\Throwable $e) {
                    $failed[] = [
                        'row'    => $row['row'],
                        'errors' => ['general' => [$e instanceof QueryException
                            ? 'Gagal disimpan — kemungkinan data duplikat dengan baris lain di file ini.'
                            : $e->getMessage()]],
                    ];
                }
            }

            if ($failed !== []) {
                DB::rollBack();
                $created = [];
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        if ($failed === []) {
            // Audit SESUDAH commit (non-blocking): hanya aksi Super Admin (keputusan pemilik A).
            $user = $this->currentUser();

            if ($user->role === 'super_admin') {
                foreach ($created as $student) {
                    app(AuditLogService::class)->record($user, 'student_create', $student->user);
                }
            }
        }

        usort($failed, fn ($a, $b) => $a['row'] <=> $b['row']);

        $rejectedRows = count(array_unique(array_column($failed, 'row')));

        return [
            'committed'       => $failed === [],
            'total_rows'      => $total,
            'processed_rows'  => $total,
            'successful_rows' => $failed === [] ? $total : 0,
            'rejected_rows'   => $rejectedRows,
            'errors'          => $this->normalizeErrors($failed),
        ];
    }

    protected function normalizeErrors(array $failedRows): array
    {
        $errors = [];

        foreach ($failedRows as $failure) {
            $row = $failure['row'];

            foreach ($failure['errors'] as $field => $messages) {
                foreach ((array) $messages as $message) {
                    if ($field !== 'general') {
                        // Kegagalan validasi Form-level ($this->rules) —
                        // field-nya sudah field asli (name/nisn/gender).
                        $errors[] = [
                            'row'     => $row,
                            'field'   => $field,
                            'code'    => 'validation_failed',
                            'message' => $message,
                        ];
                        continue;
                    }

                    $decoded = json_decode($message, true);

                    if (is_array($decoded) && isset($decoded['code'], $decoded['message'])) {
                        $errors[] = [
                            'row'     => $row,
                            'field'   => $decoded['field'] ?? null,
                            'code'    => $decoded['code'],
                            'message' => $decoded['message'],
                        ];
                        continue;
                    }

                    // Throwable tak terduga (bukan hasil processRow(), mis.
                    // QueryException mentah) — tetap dilaporkan, jangan
                    // silent-drop, tapi code generik karena tidak terstruktur.
                    $errors[] = [
                        'row'     => $row,
                        'field'   => null,
                        'code'    => 'unexpected_error',
                        'message' => $message,
                    ];
                }
            }
        }

        return $errors;
    }
}
