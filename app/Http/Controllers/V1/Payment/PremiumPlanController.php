<?php

namespace App\Http\Controllers\V1\Payment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payment\CreatePremiumPlanRequest;
use App\Http\Requests\Payment\UpdatePremiumPlanRequest;
use App\Http\Resources\Payment\PremiumPlanResource;
use App\Services\Payment\PremiumPlanService;
use App\Traits\ApiResponseTraits;

// FEAT-PAY-001 (Contract Payment bagian 3; Matrix #78, #79). Controller tipis: aturan di PremiumPlanService.
// GET: Student (paket aktif) dan Super Admin (semua). POST/PATCH: Super Admin saja (middleware di route).

class PremiumPlanController extends Controller
{
    use ApiResponseTraits;

    public function __construct(protected PremiumPlanService $service) {}

    public function index()
    {
        return $this->successResponse(PremiumPlanResource::collection($this->service->list(auth('api')->user())));
    }

    public function store(CreatePremiumPlanRequest $request)
    {
        $plan = $this->service->create(auth('api')->user(), $request->validated());

        return $this->successResponse(new PremiumPlanResource($plan), null, 201);
    }

    public function update(UpdatePremiumPlanRequest $request, int $id)
    {
        $plan = $this->service->update(auth('api')->user(), $id, $request->validated());

        return $this->successResponse(new PremiumPlanResource($plan));
    }
}
