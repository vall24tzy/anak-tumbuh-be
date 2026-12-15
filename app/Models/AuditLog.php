<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public $timestamps = false; // append-only, cuma created_at (lihat migration)

    // FEAT-AUDIT-001 (K-3): nilai yang dipakai pada kolom entity_type (identitas entitas yang diubah).
    public const ENTITY_STUDENT = 'student';
    public const ENTITY_ROMBEL  = 'rombel';
    public const ENTITY_SCHOOL  = 'school';

    // FEAT-PAY-001 (DB errata Payment bagian 2): identitas entitas pada audit paket dan pesanan premium (<= 30 karakter).
    public const ENTITY_PREMIUM_PLAN  = 'premium_plan';
    public const ENTITY_PREMIUM_ORDER = 'premium_order';

    // PENTING: entity_type dan entity_id WAJIB ada di $fillable. Bila tidak, create() mengabaikannya
    // diam-diam (tanpa galat) dan kedua kolom tidak pernah terisi.
    protected $fillable = [
        'actor_user_id',
        'action',
        'target_user_id',
        'entity_type',
        'entity_id',
    ];

}