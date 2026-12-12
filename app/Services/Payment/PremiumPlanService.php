<?php

namespace App\Services\Payment;

use App\Models\AuditLog;
use App\Models\PremiumPlan;
use App\Models\User;
use App\Services\User\AuditLogService;
use App\Traits\ConvertsUniqueViolation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * FEAT-PAY-001 (Contract Payment bagian 3; Matrix #78, #79; KP-4, KP-8). Harga, durasi, dan status aktif paket
 * dikelola Super Admin lewat API, tanpa deploy dan tanpa migration. Perubahan hanya berlaku untuk pesanan BARU:
 * pesanan menyalin paket saat dibuat. Tidak ada DELETE (paket dinonaktifkan).
 * Audit hanya bila ada nilai yang benar-benar berubah (D-14); nilai lama/baru tidak dicatat.
 */
class PremiumPlanService
{
    use ConvertsUniqueViolation;

    public const UPDATABLE = ['name', 'duration_days', 'price_idr', 'is_active'];

    public function __construct(protected AuditLogService $audit) {}

    /** Student: hanya paket aktif. Super Admin: semua. Tanpa paginasi; urut duration_days lalu id. */
    public function list(User $user): Collection
    {
        return PremiumPlan::query()
            ->when($user->role !== 'super_admin', fn ($q) => $q->where('is_active', true))
            ->orderBy('duration_days')
            ->orderBy('id')
            ->get();
    }

    public function create(User $actor, array $data): PremiumPlan
    {
        $plan = $this->convertUniqueViolation(
            fn () => DB::transaction(fn () => PremiumPlan::create([
                'code'          => $data['code'],
                'name'          => $data['name'],
                'duration_days' => $data['duration_days'],
                'price_idr'     => $data['price_idr'],
                'is_active'     => $data['is_active'] ?? true,
            ])),
            ['premium_plans_code_unique' => fn () => ValidationException::withMessages(['code' => ['code sudah dipakai.']])]
        );

        $this->audit->record($actor, 'premium_plan_create', null, AuditLog::ENTITY_PREMIUM_PLAN, (int) $plan->id);

        return $plan;
    }

    public function update(User $actor, int $id, array $data): PremiumPlan
    {
        $plan = PremiumPlan::query()->findOrFail($id);
        $plan->fill(Arr::only($data, self::UPDATABLE));

        if ($plan->isDirty()) {
            $plan->save();
            $this->audit->record($actor, 'premium_plan_update', null, AuditLog::ENTITY_PREMIUM_PLAN, (int) $plan->id);
        }

        return $plan;
    }
}
