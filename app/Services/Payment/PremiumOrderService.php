<?php

namespace App\Services\Payment;

use App\Exceptions\ApiException;
use App\Models\PremiumOrder;
use App\Models\PremiumPlan;
use App\Models\Student;
use App\Models\User;
use App\Services\Payment\Exceptions\GatewayRejectedException;
use App\Services\Payment\Exceptions\GatewayUnavailableException;
use App\Services\Premium\PremiumResolver;
use App\Traits\PaginatesResults;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * FEAT-PAY-001 (Contract Payment bagian 4; Matrix #80, #81, #82; DF-16, DF-19; KP-2, KP-3, KP-5; T-3).
 *
 * - Nominal SELALU dari paket di database (disalin ke pesanan); tidak pernah dari klien.
 * - Hanya Student membuat pesanan, untuk dirinya sendiri.
 * - Satu pesanan `pending` per (siswa, paket): bila ada, dikembalikan (KP-5), tidak ada pesanan atau transaksi kedua.
 * - Kedaluwarsa dihitung malas saat dibaca/dibuat (tanpa cron); semua perpindahan status memakai UPDATE bersyarat
 *   `WHERE status = ...` (C-8a), tidak pernah save() bebas.
 * - T-3: pesanan `pending` tanpa payment_url dipulihkan dengan createTransaction idempoten per gatewayOrderId.
 *   Penolakan permanen penyedia = `failed` (gateway_rejected) + 422; kegagalan sementara = tetap `pending` + 502.
 * - Tidak ada data kartu, nama/kontak pembayar, atau payload mentah yang disimpan atau dicatat di log.
 */
class PremiumOrderService
{
    use PaginatesResults;

    public function __construct(
        protected PaymentGatewayManager $gateways,
        protected PremiumResolver $resolver,
        protected PremiumActivationService $activation,
    ) {}

    // ------------------------------------------------------------------ POST /premium/orders

    /** @return array{0: PremiumOrder, 1: bool}  [pesanan, dibuat baru?] */
    public function create(User $user, int $planId): array
    {
        $student = $this->currentStudent($user);

        // Penjaga fake/konfigurasi PERTAMA: 503 tanpa efek apa pun (tidak ada pesanan, tidak ada panggilan keluar).
        $gateway = $this->gateways->gateway();

        $plan = PremiumPlan::query()->find($planId);

        if ($plan === null) {
            throw ValidationException::withMessages(['plan_id' => ['plan_id tidak ditemukan.']]);
        }

        if (!$plan->is_active) {
            throw new ApiException('plan_not_available', 422, 'Paket tidak tersedia.', [
                ['field' => 'plan_id', 'reason' => 'plan_not_available', 'message' => 'Paket tidak aktif.'],
            ]);
        }

        $t = $this->now();
        $this->expireDue($student->id, $t);

        [$order, $created] = $this->findOrCreatePending($student, $plan, $gateway, $t);

        // T-3: pesanan (baru atau lama) tanpa payment_url -> panggil createTransaction (idempoten per gatewayOrderId).
        if ($order->payment_url === null) {
            $order = $this->provision($order, $gateway);
        }

        return [$order->load('plan'), $created];
    }

    /** @return array{0: PremiumOrder, 1: bool} */
    protected function findOrCreatePending(Student $student, PremiumPlan $plan, PaymentGateway $gateway, CarbonImmutable $t): array
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($student, $plan, $gateway, $t) {
                    $existing = PremiumOrder::query()
                        ->where('student_id', $student->id)
                        ->where('plan_id', $plan->id)
                        ->where('status', PremiumOrder::STATUS_PENDING)
                        ->where('expires_at', '>', PremiumResolver::toDb($t))
                        ->lockForUpdate()
                        ->first();

                    if ($existing !== null) {
                        return [$existing, false];
                    }

                    $expiresAt = $t->addMinutes((int) config('payment.order_ttl_minutes', 1440));

                    $order = PremiumOrder::create([
                        'student_id'       => $student->id,
                        'plan_id'          => $plan->id,
                        'plan_code'        => $plan->code,
                        'plan_name'        => $plan->name,
                        'duration_days'    => $plan->duration_days,
                        'amount_idr'       => $plan->price_idr,
                        'status'           => PremiumOrder::STATUS_PENDING,
                        'gateway'          => $gateway->code(),
                        'gateway_order_id' => 'ATP-TMP-' . Str::lower(Str::random(20)),
                        'expires_at'       => PremiumResolver::toDb($expiresAt),
                    ]);

                    // id pesanan baru diketahui setelah insert: id ikut dalam gatewayOrderId untuk penelusuran.
                    $order->gateway_order_id = 'ATP-' . $order->id . '-' . Str::lower(Str::random(8));
                    $order->save();

                    return [$order, true];
                });
            } catch (UniqueConstraintViolationException $e) {
                // Balapan: permintaan lain sudah membuat pesanan pending untuk (siswa, paket). Baca pemenangnya.
                if ($attempt >= 2 || !str_contains($e->getMessage(), 'uq_premium_orders_one_pending_per_student_plan')) {
                    throw $e;
                }

                $this->expireDue($student->id, $t);
            }
        }
    }

    /** Langkah createTransaction + simpan payment_url (Contract 4.1 butir 4-5; T-3; N-2). */
    protected function provision(PremiumOrder $order, PaymentGateway $gateway): PremiumOrder
    {
        // C-7 / N-2 (keputusan pemilik 10 Des 2026; Contract 3.2): batas minimum nominal diperiksa SAAT TRANSAKSI
        // DIBUAT, bukan saat paket dibuat. Nominal di bawah batas = penolakan permanen yang sama dengan penolakan
        // penyedia (pesanan `failed`/`gateway_rejected`, 422), tanpa memanggil penyedia.
        if ((int) $order->amount_idr < (int) config('payment.min_amount_idr', 1)) {
            $this->rejectPermanently($order);
        }

        try {
            $tx = $gateway->createTransaction(
                $order->gateway_order_id,
                (int) $order->amount_idr,
                PremiumResolver::parseUtc($order->getRawOriginal('expires_at')),
                'Premium ANAKTUMBUH ' . $order->plan_name,
                config('payment.return_url') ?: null,
            );
        } catch (GatewayRejectedException) {
            $this->rejectPermanently($order);
        } catch (GatewayUnavailableException) {
            // Pesanan tetap `pending` tanpa payment_url: POST berikutnya memulihkannya (idempoten) atau kedaluwarsa.
            Log::warning('premium order: gateway unavailable', ['order_id' => $order->id]);

            throw new ApiException('payment_gateway_error', 502, 'Penyedia pembayaran tidak dapat dihubungi. Coba lagi.', [
                ['field' => 'gateway', 'reason' => 'gateway_unavailable', 'message' => 'Penyedia pembayaran tidak dapat dihubungi.'],
            ]);
        }

        PremiumOrder::query()
            ->whereKey($order->id)
            ->where('status', PremiumOrder::STATUS_PENDING)
            ->update(['payment_url' => $tx->paymentUrl, 'gateway_reference' => $tx->gatewayReference]);

        return PremiumOrder::query()->findOrFail($order->id);
    }

    /** Penolakan permanen: pesanan `failed` (UPDATE bersyarat, C-8a) lalu 422 `payment_gateway_error`. */
    protected function rejectPermanently(PremiumOrder $order): never
    {
        PremiumOrder::query()
            ->whereKey($order->id)
            ->where('status', PremiumOrder::STATUS_PENDING)
            ->update([
                'status'         => PremiumOrder::STATUS_FAILED,
                'failure_reason' => PremiumOrder::FAILURE_GATEWAY_REJECTED,
            ]);

        Log::warning('premium order: gateway rejected transaction', ['order_id' => $order->id]);

        throw new ApiException('payment_gateway_error', 422, 'Penyedia pembayaran menolak transaksi.', [
            ['field' => 'gateway', 'reason' => 'gateway_rejected', 'message' => 'Penyedia pembayaran menolak transaksi ini.'],
        ]);
    }

    // ------------------------------------------------------------------ GET /premium/orders

    public function list(User $user, array $filters): LengthAwarePaginator
    {
        $t = $this->now();
        $query = PremiumOrder::query();

        if ($user->role === 'student') {
            $student = $this->currentStudent($user);
            $this->expireDue($student->id, $t);
            $query->where('student_id', $student->id);
        } else {
            $this->expireDue(null, $t);
            $query->with(['student.school']);

            if (!empty($filters['student_id'])) {
                $query->where('student_id', (int) $filters['student_id']);
            }

            if (!empty($filters['school_id'])) {
                $schoolId = (int) $filters['school_id'];
                $query->whereHas('student', fn ($q) => $q->where('school_id', $schoolId));
            }

            if (!empty($filters['plan_id'])) {
                $query->where('plan_id', (int) $filters['plan_id']);
            }

            // created_from inklusif (00:00 UTC); created_to inklusif sampai akhir hari (batas atas = hari berikutnya).
            if (!empty($filters['created_from'])) {
                $query->where('created_at', '>=', $this->dayStart($filters['created_from']));
            }

            if (!empty($filters['created_to'])) {
                $query->where('created_at', '<', $this->dayStart($filters['created_to'])->addDay());
            }
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $query->orderByDesc('created_at')->orderByDesc('id');

        return $this->paginateQuery($query, $filters);
    }

    // ------------------------------------------------------------------ GET /premium/orders/{id}

    public function show(User $user, int $id): PremiumOrder
    {
        $t = $this->now();
        $query = PremiumOrder::query()->whereKey($id)->with(['student.school']);

        if ($user->role === 'student') {
            // Pesanan siswa lain = 404 (sama dengan id yang tidak ada).
            $query->where('student_id', $this->currentStudent($user)->id);
        }

        $order = $query->firstOrFail();

        PremiumOrder::query()
            ->whereKey($order->id)
            ->where('status', PremiumOrder::STATUS_PENDING)
            ->where('expires_at', '<=', PremiumResolver::toDb($t))
            ->update(['status' => PremiumOrder::STATUS_EXPIRED]);

        $order = $order->fresh(['student.school']);

        if ($this->shouldVerify($order, $t)) {
            $this->verifyWithGateway($order, $t);
            $order = $order->fresh(['student.school']);
        }

        return $order;
    }

    /**
     * Contract 4.3: verifikasi saat baca hanya untuk pesanan `pending` yang belum kedaluwarsa, dibuat lebih dari 60
     * detik lalu, dan terakhir diperiksa lebih dari 30 detik lalu. Pesanan `expired`/`failed` TIDAK diperiksa ulang
     * (C-3b, batas yang diterima): pemulihannya hanya lewat webhook atau manual.
     */
    protected function shouldVerify(PremiumOrder $order, CarbonImmutable $t): bool
    {
        if ($order->status !== PremiumOrder::STATUS_PENDING) {
            return false;
        }

        $created = PremiumResolver::parseUtc($order->getRawOriginal('created_at'));
        $checked = PremiumResolver::parseUtc($order->getRawOriginal('gateway_checked_at'));

        if ($created === null || $created->greaterThan($t->subSeconds((int) config('payment.verify_after_seconds', 60)))) {
            return false;
        }

        return $checked === null
            || $checked->lessThanOrEqualTo($t->subSeconds((int) config('payment.verify_interval_seconds', 30)));
    }

    protected function verifyWithGateway(PremiumOrder $order, CarbonImmutable $t): void
    {
        // gateway_checked_at diisi juga saat inquiry GAGAL (C-3a), supaya GET berulang tidak memanggil penyedia
        // yang sedang bermasalah setiap kali.
        DB::table('premium_orders')->where('id', $order->id)->update(['gateway_checked_at' => PremiumResolver::toDb($t)]);

        try {
            $inquiry = $this->gateways->gateway()->inquire($order->gateway_order_id);
        } catch (ApiException|GatewayUnavailableException) {
            return; // penyedia tidak dapat dihubungi/tidak aktif: status tersimpan dikembalikan tanpa galat
        }

        if ($inquiry->status === 'paid') {
            if ($inquiry->amountIdr === (int) $order->amount_idr) {
                $this->activation->activate($order->id);
            } else {
                Log::warning('premium order: inquiry paid with different amount', ['order_id' => $order->id]);
            }

            return;
        }

        if ($inquiry->status === 'failed' || $inquiry->status === 'expired') {
            PremiumOrder::query()
                ->whereKey($order->id)
                ->where('status', PremiumOrder::STATUS_PENDING)
                ->update($inquiry->status === 'failed'
                    ? ['status' => PremiumOrder::STATUS_FAILED, 'failure_reason' => PremiumOrder::FAILURE_GATEWAY_FAILED]
                    : ['status' => PremiumOrder::STATUS_EXPIRED]);
        }
    }

    // ------------------------------------------------------------------ util

    /** UPDATE bersyarat: pending yang lewat expires_at menjadi expired. $studentId null = seluruh tabel (Super Admin). */
    public function expireDue(?int $studentId, CarbonImmutable $t): void
    {
        PremiumOrder::query()
            ->when($studentId !== null, fn ($q) => $q->where('student_id', $studentId))
            ->where('status', PremiumOrder::STATUS_PENDING)
            ->where('expires_at', '<=', PremiumResolver::toDb($t))
            ->update(['status' => PremiumOrder::STATUS_EXPIRED]);
    }

    protected function now(): CarbonImmutable
    {
        return $this->resolver->now()->setMicrosecond(0);
    }

    protected function dayStart(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $date, 'UTC')->startOfDay();
    }

    protected function currentStudent(User $user): Student
    {
        $student = $user->student;

        if (!$student) {
            throw new ApiException('forbidden', 403, 'Profil Student tidak ditemukan untuk akun ini');
        }

        return $student;
    }
}
