<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\V1\Student\StudentController;
use App\Http\Controllers\V1\Student\StudentImportController;

// API Contract v1.2 §17. TIDAK ADA PUT/DELETE — Matrix #12 (hard delete DENY
// semua role). Create/Update Teacher only (Matrix #7/#10); SA/HM tidak create/
// update Student.
Route::prefix('students')
    ->middleware('jwt')
    ->group(function () {
        Route::get('/', [StudentController::class, 'index']);
        Route::get('/{id}', [StudentController::class, 'show']);
        // F-06: foto Student privat. Otorisasi di service = scope GET /students/{id}.
        Route::get('/{id}/photo', [StudentController::class, 'photo'])->name('students.photo');

        // FEAT-ADMIN-002 (DS-02): create Student juga untuk Super Admin (global). Update/reset-password tetap Teacher.
        Route::post('/', [StudentController::class, 'store'])->middleware('role:teacher,super_admin');

        Route::middleware('role:teacher')->group(function () {
            Route::patch('/{id}', [StudentController::class, 'update']);
            Route::post('/{id}/reset-password', [StudentController::class, 'resetPassword'])
                ->middleware('throttle.password');
        });
    });

// IMPORT-001 — API Contract v1.2 §18/§28. Teacher only, own active rombel.
// Path top-level "student-imports" (BUKAN nested di bawah "students") sesuai
// kontrak — menggantikan path lama "students/import/*" (role:1,2,3, SA/HM
// diizinkan) yang sudah tidak sesuai baseline final.
Route::prefix('student-imports')
    // FEAT-ADMIN-002 (DS-02): + Super Admin. status tetap hanya terbaca oleh PEMILIK batch (F-32).
    ->middleware(['jwt', 'role:teacher,super_admin'])
    ->group(function () {
        Route::get('template', [StudentImportController::class, 'template']);
        Route::post('preview', [StudentImportController::class, 'preview']);
        Route::post('commit', [StudentImportController::class, 'commit']);
        // NOTE-09 — endpoint status/polling queue, tidak ada di API Contract
        // v1.2, dipertahankan sebagai technical necessity (lihat instruksi
        // task poin 6 & docs/db-gap-analysis.md).
        Route::get('status/{batchId}', [StudentImportController::class, 'status']);
    });
