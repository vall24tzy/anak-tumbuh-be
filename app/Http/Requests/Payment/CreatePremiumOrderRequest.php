<?php

namespace App\Http\Requests\Payment;

use App\Exceptions\ApiException;
use Illuminate\Foundation\Http\FormRequest;

// FEAT-PAY-001 (Contract Payment 4.1; Matrix #80): POST /premium/orders, Student saja. Body HANYA { plan_id }.
// Field lain (amount, price, price_idr, duration_days, student_id, ...) ditolak 422 field_not_accepted: nominal
// tidak pernah dari klien. plan_id yang tidak ada: 422 validation_failed (rule exists; pola N-1).

class CreatePremiumOrderRequest extends FormRequest
{
    protected array $ignored = ['_method'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', 'min:1', 'exists:premium_plans,id'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $details = [];

        foreach (array_keys($this->all()) as $field) {
            if ($field === 'plan_id' || in_array($field, $this->ignored, true)) {
                continue;
            }

            $details[] = [
                'field'   => (string) $field,
                'reason'  => 'field_not_accepted',
                'message' => "{$field} tidak diterima; nominal dibaca dari paket.",
            ];
        }

        if ($details !== []) {
            throw new ApiException('field_not_accepted', 422, 'Field tidak diterima.', $details);
        }
    }

    public function planId(): int
    {
        return (int) $this->validated()['plan_id'];
    }
}
