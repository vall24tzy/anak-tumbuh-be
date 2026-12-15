<?php

use App\Http\Controllers\V1\Premium\PremiumController;
use Illuminate\Support\Facades\Route;

// FEAT-PREM-001 (DF-08, DF-09; addendum FEAT-Premium bagian 3; Matrix #72, #74). Hanya Super Admin.
// Tidak ada route baru di bawah /rombels selain PATCH /rombels/{id}/premium (Matrix #16 tidak berubah); daftar
// rombel untuk memilih rombel premium lewat GET /schools/{school_id}/rombels (baca saja).
// whereNumber: id bukan angka -> 404 (bukan TypeError 500 pada parameter `int`).
Route::middleware(['jwt', 'role:super_admin'])->group(function () {
    Route::patch('students/{id}/premium', [PremiumController::class, 'student'])->whereNumber('id');
    Route::post('students/premium/bulk', [PremiumController::class, 'bulk']);
    Route::patch('rombels/{id}/premium', [PremiumController::class, 'rombel'])->whereNumber('id');
    Route::patch('schools/{id}/premium', [PremiumController::class, 'school'])->whereNumber('id');
    Route::get('schools/{school_id}/rombels', [PremiumController::class, 'schoolRombels'])->whereNumber('school_id');
});
