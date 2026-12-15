<?php

namespace App\Services\Payment;

use App\Models\AuditLog;
use App\Models\PremiumOrder;
use App\Models\Student;
use App\Services\Premium\PremiumResolver;
use App\Services\User\AuditLogService;
use Closure;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FEAT-PAY-001 (Contract Payment 7.2; KP-1, KP-3): aktivasi premium dari pembayaran. Dipakai verifikasi saat baca
 * (GET /premium/orders/{id}, FEAT-PAY-001) dan webhook (FEAT-PAY-002) dengan kode yang SAMA.
 *
 * Satu DB::transaction; penguncian baris pesanan LALU siswa (urutan tetap, tanpa deadlock):
 *  1. pesanan sudah `paid` -> `duplicate`, tanpa efek;
 *  2. from = max(T, students.premium_until) (kosong = T); until = from + duration_days (SALINAN pada pesanan);
 *     T, from, until selalu detik penuh;
 *  3. UPDATE pesanan BERSYARAT (status pending/expired/failed -> paid; C-8a) menulis status, paid_at, activated_from,
 *     activated_until sekaligus (memenuhi CHECK ck_premium_orders_paid_complete);
 *  4. students.premium_until = until lewat query langsung (bukan $fillable);
 *  5. $recordEvent (FEAT-PAY-002: baris payment_webhook_events `processed`) dipanggil DI DALAM transaksi yang sama;
 *  6. SETELAH commit: audit `premium_order_paid` (aktor = siswa pembayar, KP-1), non-blocking.
 * Hanya tingkat siswa yang disentuh; premium kelas dan sekolah tidak berubah.
 */
class PremiumActivationService
{
    public function __construct(
        protected PremiumResolver $resolver,
        protected AuditLogService $audit,
    ) {}

    /**
     * @param  Closure(PremiumOrder, CarbonImmutable): void|null  $recordEvent  dipanggil di dalam transaksi, hanya
     *         bila aktivasi benar-benar terjadi.
     */
    public function activate(int $orderId, ?Closure $recordEvent = null): ActivationResult
    {
        $t = $this->resolver->now()->setMicrosecond(0);

        $activated = DB::transaction(function () use ($orderId, $t, $recordEvent): bool {
            $order = PremiumOrder::query()->whereKey($orderId)->lockForUpdate()->first();

            if ($order === null || $order->status === PremiumOrder::STATUS_PAID) {
                return false;
            }

            $student = Student::query()->whereKey($order->student_id)->lockForUpdate()->firstOrFail();

            $current = PremiumResolver::parseUtc($student->getRawOriginal('premium_until'));
            $from = ($current !== null && $current->greaterThan($t)) ? $current->setMicrosecond(0) : $t;
            $until = $from->addDays((int) $order->duration_days);

            $affected = DB::table('premium_orders')
                ->where('id', $order->id)
                ->whereIn('status', [
                    PremiumOrder::STATUS_PENDING,
                    PremiumOrder::STATUS_EXPIRED,
                    PremiumOrder::STATUS_FAILED,
                ])
                ->update([
                    'status'          => PremiumOrder::STATUS_PAID,
                    'paid_at'         => PremiumResolver::toDb($t),
                    'activated_from'  => PremiumResolver::toDb($from),
                    'activated_until' => PremiumResolver::toDb($until),
                    'updated_at'      => PremiumResolver::toDb($t),
                ]);

            if ($affected === 0) {
                return false;
            }

            DB::table('students')->where('id', $student->id)->update(['premium_until' => PremiumResolver::toDb($until)]);

            if ($recordEvent !== null) {
                $recordEvent($order, $t);
            }

            return true;
        });

        $order = PremiumOrder::query()->find($orderId);

        if (!$activated) {
            return new ActivationResult(ActivationResult::DUPLICATE, $order);
        }

        $user = $order->student?->user;

        if ($user !== null) {
            $this->audit->record($user, 'premium_order_paid', $user, AuditLog::ENTITY_PREMIUM_ORDER, (int) $order->id);
        }

        return new ActivationResult(ActivationResult::PROCESSED, $order);
    }
}
