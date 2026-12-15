<?php

namespace App\Http\Requests\Payment;

use Illuminate\Foundation\Http\FormRequest;

// FEAT-PAY-001 (Contract Payment 3.2; Matrix #79): POST /premium/plans, Super Admin saja.
// code: ^[a-z0-9_-]{2,30}$, unik, tidak dapat diubah setelah dibuat. price_idr: bilangan bulat >= 1 (batas minimum
// penyedia diperiksa saat membuat transaksi, bukan di sini; keputusan Pemilik 10 Des 2026). duration_days: 1..3650.

class CreatePremiumPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // otorisasi role sudah dihandle middleware jwt+role
    }

    public function rules(): array
    {
        return [
            'code'          => ['required', 'string', 'regex:/^[a-z0-9_-]{2,30}$/', 'unique:premium_plans,code'],
            'name'          => ['required', 'string', 'max:100'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'price_idr'     => ['required', 'integer', 'min:1'],
            'is_active'     => ['sometimes', 'boolean'],
        ];
    }
}
