<?php

namespace App\Http\Controllers\V1\Student;

use App\Http\Requests\User\ResetPasswordRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Student\CreateStudentRequest;
use App\Http\Requests\Student\PaginatedListRequest;
use App\Http\Requests\Student\UpdateStudentRequest;
use App\Http\Resources\Student\StudentListResource;
use App\Http\Resources\Student\StudentResource;
use App\Services\Student\StudentHabitService;
use App\Services\Student\StudentService;
use App\Traits\ApiResponseTraits;

// API Contract v1.2 §17. TIDAK ADA destroy() — Matrix #12: hard delete DENY
// semua role, lifecycle (inactive/graduated) di STUDENT-LIFECYCLE-001.

class StudentController extends Controller
{
    use ApiResponseTraits;

    public function __construct(protected StudentService $service) {}

    public function index(PaginatedListRequest $request)
    {
        $paginator = $this->service->index($request->validated());

        return $this->successResponse(
            // INTEG-QR-001: hanya LIST yang memakai StudentListResource (+qr_regenerated_at untuk Teacher).
            StudentListResource::collection($paginator->getCollection()),
            meta: StudentHabitService::paginationMeta($paginator),
        );
    }

    public function store(CreateStudentRequest $request)
    {
        $student = $this->service->store($request->validated());
        return $this->successResponse(new StudentResource($student), code: 201);
    }

    public function show(int $id)
    {
        return $this->successResponse(new StudentResource($this->service->showWithPremium($id)));
    }

    // F-06: foto Student privat; otorisasi sama dengan show().
    public function photo(int $id)
    {
        return $this->service->photo($id);
    }

    public function update(UpdateStudentRequest $request, int $id)
    {
        $student = $this->service->update($id, $request->validated());
        return $this->successResponse(new StudentResource($student));
    }

    public function resetPassword(ResetPasswordRequest $request, int $id)
    {
        $student = $this->service->resetPassword($id, $request->validated());
        return $this->successResponse(new StudentResource($student));
    }
}
