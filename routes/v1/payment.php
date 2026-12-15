<?php

use App\Http\Controllers\V1\Payment\PremiumOrderController;
use App\Http\Controllers\V1\Payment\PremiumPlanController;
use Illuminate\Support\Facades\Route;

// FEAT-PAY-001 (Contract Payment bagian 3, 4; Matrix #78 sampai #81). Tanpa middleware `premium`: siswa non-premium
// justru memakai endpoint ini untuk membeli. Webhook (/webhooks/payment, publik) BUKAN bagian task ini (FEAT-PAY-002).
// Headmaster dan Teacher: 403 pada semua endpoint ini (CheckRole).

// Student dan Super Admin: baca paket dan pesanan.
Route::middleware(['jwt', 'role:student,super_admin'])->group(function () {
    Route::get('premium/plans', [PremiumPlanController::class, 'index']);
    Route::get('premium/orders', [PremiumOrderController::class, 'index']);
    Route::get('premium/orders/{id}', [PremiumOrderController::class, 'show'])->whereNumber('id');
});

// Super Admin saja: kelola paket (tidak ada DELETE).
Route::middleware(['jwt', 'role:super_admin'])->group(function () {
    Route::post('premium/plans', [PremiumPlanController::class, 'store']);
    Route::patch('premium/plans/{id}', [PremiumPlanController::class, 'update'])->whereNumber('id');
});

// Student saja, untuk dirinya sendiri. Urutan middleware: jwt -> role -> throttle khusus (10/menit per akun).
Route::middleware(['jwt', 'role:student', 'throttle.premium-order'])->group(function () {
    Route::post('premium/orders', [PremiumOrderController::class, 'store']);
});
