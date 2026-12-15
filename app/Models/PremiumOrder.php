<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// FEAT-PAY-001 (Contract Payment bagian 4, 5; DB errata 1.2). Kolom waktu sengaja TANPA cast Eloquent (nilai UTC
// string `Y-m-d H:i:s`, dibaca lewat PremiumResolver::parseUtc/isoFromDb), sama dengan premium_until.
// Perpindahan status selain pembuatan memakai UPDATE bersyarat `WHERE status = ...` (C-8a), bukan save() bebas.
class PremiumOrder extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID    = 'paid';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_FAILED  = 'failed';

    public const STATUSES = [self::STATUS_PENDING, self::STATUS_PAID, self::STATUS_EXPIRED, self::STATUS_FAILED];

    public const FAILURE_GATEWAY_REJECTED = 'gateway_rejected';
    public const FAILURE_GATEWAY_FAILED   = 'gateway_failed';

    protected $fillable = [
        'student_id', 'plan_id', 'plan_code', 'plan_name', 'duration_days', 'amount_idr',
        'status', 'gateway', 'gateway_order_id', 'expires_at',
    ];

    protected $casts = [
        'duration_days' => 'integer',
        'amount_idr'    => 'integer',
    ];

    /**
     * created_at/updated_at ditulis dalam UTC apa pun APP_TIMEZONE: kolom bertipe timestamp tanpa zona dan dibaca
     * kembali sebagai UTC (PremiumResolver::isoFromDb), sama dengan kolom waktu lain pada tabel ini.
     */
    public function freshTimestamp()
    {
        return \Illuminate\Support\Facades\Date::now()->utc();
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function plan()
    {
        return $this->belongsTo(PremiumPlan::class, 'plan_id');
    }
}
