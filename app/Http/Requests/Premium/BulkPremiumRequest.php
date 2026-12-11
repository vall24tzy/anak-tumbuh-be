<?php

namespace App\Http\Requests\Premium;

use Illuminate\Foundation\Http\FormRequest;

// FEAT-PREM-001 (addendum FEAT-Premium bagian 3.4): POST /students/premium/bulk
// { "student_ids": [55, 56], "premium_until": ISO|null }. student_ids: 1 sampai 200 id, unik. Lebih dari 200 atau
// duplikat -> 422 validation_failed. Id yang tidak ada ditangani PremiumService (422 dengan reason not_found).

class BulkPremiumRequest extends FormRequest
{
    use ParsesPremiumUntil;

    public function authorize(): bool
    {
        return true; // otorisasi role sudah dihandle middleware jwt+role
    }

    public function rules(): array
    {
        return $this->premiumUntilRules() + [
            'student_ids'   => ['required', 'array', 'min:1', 'max:200'],
            'student_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    /** @return int[] urutan sama dengan request. */
    public function studentIds(): array
    {
        return array_map('intval', array_values($this->validated()['student_ids']));
    }
}
