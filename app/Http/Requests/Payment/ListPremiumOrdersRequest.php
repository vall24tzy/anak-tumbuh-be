<?php

namespace App\Http\Requests\Payment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// FEAT-PAY-001 (Contract Payment 4.2): GET /premium/orders. page, per_page (§7: per_page > 100 = 422), status
// (empat nilai). Filter student_id, school_id, plan_id, created_from, created_to HANYA untuk Super Admin; untuk
// Student: 422 validation_failed. Tanggal YYYY-MM-DD (UTC).

class ListPremiumOrdersRequest extends FormRequest
{
    private const SUPER_ADMIN_ONLY = ['student_id', 'school_id', 'plan_id', 'created_from', 'created_to'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isSuperAdmin = auth('api')->user()?->role === 'super_admin';

        $rules = [
            'page'     => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status'   => ['sometimes', Rule::in(['pending', 'paid', 'expired', 'failed'])],
        ];

        $adminRules = [
            'student_id'   => ['sometimes', 'integer', 'min:1'],
            'school_id'    => ['sometimes', 'integer', 'min:1'],
            'plan_id'      => ['sometimes', 'integer', 'min:1'],
            'created_from' => ['sometimes', 'date_format:Y-m-d'],
            'created_to'   => ['sometimes', 'date_format:Y-m-d'],
        ];

        foreach (self::SUPER_ADMIN_ONLY as $field) {
            $rules[$field] = $isSuperAdmin ? $adminRules[$field] : ['prohibited'];
        }

        return $rules;
    }
}
