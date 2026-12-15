<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// FEAT-PAY-001 (Contract Payment bagian 3; Matrix #78, #79). Ditulis hanya lewat PremiumPlanService (Super Admin).
class PremiumPlan extends Model
{
    protected $fillable = ['code', 'name', 'duration_days', 'price_idr', 'is_active'];

    protected $casts = [
        'duration_days' => 'integer',
        'price_idr'     => 'integer',
        'is_active'     => 'boolean',
    ];
}
