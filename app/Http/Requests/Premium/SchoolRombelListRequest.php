<?php

namespace App\Http\Requests\Premium;

use Illuminate\Foundation\Http\FormRequest;

// FEAT-PREM-001 (addendum FEAT-Premium bagian 3.5): GET /schools/{school_id}/rombels. Query: academic_year_id
// (opsional), page, per_page (default 20, maksimum 100; di luar batas -> 422, pola PaginationRequest).

class SchoolRombelListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => ['sometimes', 'integer', 'min:1'],
            'page'             => ['sometimes', 'integer', 'min:1'],
            'per_page'         => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
