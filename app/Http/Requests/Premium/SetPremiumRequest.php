<?php

namespace App\Http\Requests\Premium;

use Illuminate\Foundation\Http\FormRequest;

// FEAT-PREM-001: PATCH /students/{id}/premium, /rombels/{id}/premium, /schools/{id}/premium (Super Admin).
// Aturan body ada di ParsesPremiumUntil.

class SetPremiumRequest extends FormRequest
{
    use ParsesPremiumUntil;

    public function authorize(): bool
    {
        return true; // otorisasi role sudah dihandle middleware jwt+role
    }

    public function rules(): array
    {
        return $this->premiumUntilRules();
    }
}
