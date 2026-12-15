<?php

namespace App\Http\Controllers\V1\Payment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payment\CreatePremiumOrderRequest;
use App\Http\Requests\Payment\ListPremiumOrdersRequest;
use App\Http\Resources\Payment\PremiumOrderResource;
use App\Services\Payment\PremiumOrderService;
use App\Traits\ApiResponseTraits;
use App\Traits\PaginatesResults;

// FEAT-PAY-001 (Contract Payment bagian 4; Matrix #80, #81). Controller tipis: aturan di PremiumOrderService.
// POST: Student saja (throttle 10/menit per akun). GET: Student (milik sendiri) dan Super Admin (semua).
// Tanpa middleware `premium`: justru dipakai siswa non-premium untuk membeli.

class PremiumOrderController extends Controller
{
    use ApiResponseTraits, PaginatesResults;

    public function __construct(protected PremiumOrderService $service) {}

    public function store(CreatePremiumOrderRequest $request)
    {
        [$order, $created] = $this->service->create(auth('api')->user(), $request->planId());

        return $this->successResponse(new PremiumOrderResource($order), null, $created ? 201 : 200);
    }

    public function index(ListPremiumOrdersRequest $request)
    {
        return $this->paginatedResponse(
            PremiumOrderResource::class,
            $this->service->list(auth('api')->user(), $request->validated())
        );
    }

    public function show(int $id)
    {
        return $this->successResponse(new PremiumOrderResource($this->service->show(auth('api')->user(), $id)));
    }
}
