<?php

use App\Http\Controllers\V1\Student\QrCardController;
use App\Http\Controllers\V1\Student\QrTokenController;
use Illuminate\Support\Facades\Route;

// API Contract v1.2 §10/§17 (menumpang scope reset-password Student).
// Ditaruh terpisah dari routes/v1/student.php karena path top-level
// /qr-tokens/{student_id}/... bukan /students/... — pola sama dengan
// routes/v1/student-lifecycle.php untuk /rombels/{id}/bulk-graduate.
// FEAT-ADMIN-001 (DS-03): Super Admin ditambahkan (global). Teacher tetap own active rombel.
Route::middleware(['jwt', 'role:teacher,super_admin'])
    ->post('qr-tokens/{studentId}/regenerate', [QrTokenController::class, 'regenerate']);

// FEAT-QR-001 (DF-07, Matrix #70): kartu QR sekelas. Teacher own active rombel; FEAT-ADMIN-001 (DS-03): Super Admin global.
// Urutan middleware WAJIB jwt -> role -> throttle khusus: `throttle.qr-cards` BUKAN `throttle:` bawaan
// (yang berjalan sebelum jwt/role sehingga kuncinya jatuh ke satu bucket `anon`).
// Tidak bentrok dengan routes/v1/rombel.php dan routes/v1/student-lifecycle.php (sufiks /qr-cards berbeda).
Route::middleware(['jwt', 'role:teacher,super_admin', 'throttle.qr-cards'])
    ->whereNumber('rombel_id')
    ->post('rombels/{rombel_id}/qr-cards', [QrCardController::class, 'store']);
