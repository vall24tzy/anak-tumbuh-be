<?php

namespace App\Http\Requests\Payment;

use App\Exceptions\ApiException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

// FEAT-PAY-001 (Contract Payment 3.3; Matrix #79): PATCH /premium/plans/{id}, Super Admin saja.
// Allowlist: name, duration_days, price_idr, is_active. Field lain (termasuk code dan id) ditolak 422 protected_field
// dan SELURUH request ditolak (pola F-45; tanpa silent-drop). Body tanpa satu pun field allowlist: 422.
// Harga dan durasi hanya berlaku untuk pesanan BARU (pesanan lama menyimpan salinan).

class UpdatePremiumPlanRequest extends FormRequest
{
    protected array $allowed = ['name', 'duration_days', 'price_idr', 'is_active'];

    // Key teknis method-spoofing, bukan field data (F-46).
    protected array $ignored = ['_method'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'          => ['sometimes', 'required', 'string', 'max:100'],
            'duration_days' => ['sometimes', 'required', 'integer', 'min:1', 'max:3650'],
            'price_idr'     => ['sometimes', 'required', 'integer', 'min:1'],
            'is_active'     => ['sometimes', 'required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $details = [];

        foreach (array_keys($this->all()) as $field) {
            if (in_array($field, $this->ignored, true) || in_array($field, $this->allowed, true)) {
                continue;
            }

            $details[] = [
                'field'   => $field,
                'reason'  => 'protected_field',
                'message' => "{$field} tidak dapat diubah melalui endpoint ini",
            ];
        }

        if ($details !== []) {
            throw new ApiException('protected_field', 422, $details[0]['message'], $details);
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach ($this->allowed as $field) {
                if ($this->has($field)) {
                    return;
                }
            }

            $validator->errors()->add('body', 'Kirim sekurang-kurangnya satu field: ' . implode(', ', $this->allowed) . '.');
        });
    }
}
