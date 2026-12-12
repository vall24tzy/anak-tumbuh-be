<?php

namespace Database\Seeders;

use App\Models\PremiumPlan;
use Illuminate\Database\Seeder;

/**
 * FEAT-PAY-001 (Contract Payment bagian 3; errata DB 1.1, 4): dua paket awal. DIJALANKAN MANUAL oleh Pemilik pada
 * lingkungan yang dituju (sengaja TIDAK dipanggil DatabaseSeeder):
 *   php artisan db:seed --class=PremiumPlanSeeder
 *
 * Harga di bawah adalah NILAI AWAL SEMENTARA (keputusan Pemilik 10 Des 2026), bukan harga final. Harga, durasi, dan
 * status aktif dikelola Super Admin lewat `PATCH /api/v1/premium/plans/{id}` tanpa deploy dan tanpa migration.
 * firstOrCreate per `code`: menjalankan seeder lagi TIDAK menimpa harga yang sudah diubah Super Admin.
 */
class PremiumPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['code' => 'monthly', 'name' => 'Premium Bulanan', 'duration_days' => 30,  'price_idr' => 15000],
            ['code' => 'yearly',  'name' => 'Premium Tahunan', 'duration_days' => 365, 'price_idr' => 150000],
        ];

        foreach ($plans as $plan) {
            PremiumPlan::firstOrCreate(['code' => $plan['code']], $plan + ['is_active' => true]);
        }
    }
}
