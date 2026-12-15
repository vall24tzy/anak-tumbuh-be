<?php

namespace App\Http\Controllers\V1\Premium;

use App\Http\Controllers\Controller;
use App\Http\Requests\Premium\BulkPremiumRequest;
use App\Http\Requests\Premium\SchoolRombelListRequest;
use App\Http\Requests\Premium\SetPremiumRequest;
use App\Http\Resources\Premium\RombelPremiumResource;
use App\Services\Premium\PremiumService;
use App\Traits\ApiResponseTraits;
use App\Traits\PaginatesResults;

// FEAT-PREM-001 (DF-08, DF-09; addendum FEAT-Premium bagian 3; Matrix #72, #74). Hanya Super Admin (route:
// jwt + role:super_admin). Controller tipis: aturan di PremiumService.

class PremiumController extends Controller
{
    use ApiResponseTraits, PaginatesResults;

    public function __construct(protected PremiumService $service) {}

    public function student(SetPremiumRequest $request, int $id)
    {
        return $this->successResponse($this->service->setForStudent($id, $request->premiumUntil()));
    }

    public function rombel(SetPremiumRequest $request, int $id)
    {
        return $this->successResponse($this->service->setForRombel($id, $request->premiumUntil()));
    }

    public function school(SetPremiumRequest $request, int $id)
    {
        return $this->successResponse($this->service->setForSchool($id, $request->premiumUntil()));
    }

    public function bulk(BulkPremiumRequest $request)
    {
        return $this->successResponse($this->service->bulkForStudents($request->studentIds(), $request->premiumUntil()));
    }

    // Matrix #74: jalur baca terpisah dan sempit; GET /rombels tetap 403 untuk Super Admin (#16 tidak berubah).
    public function schoolRombels(SchoolRombelListRequest $request, int $schoolId)
    {
        return $this->paginatedResponse(
            RombelPremiumResource::class,
            $this->service->rombelsOfSchool($schoolId, $request->validated())
        );
    }
}
