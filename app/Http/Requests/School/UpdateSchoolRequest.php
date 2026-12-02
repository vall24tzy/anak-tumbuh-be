<?php

namespace App\Http\Requests\School;

use App\Exceptions\ApiException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

// INTEG-SCHOOL-001 (D-09 FINAL, Matrix #65): PATCH /schools/{id}, Super Admin saja.
// FEAT-SCHOOL-001 (DF-06 dan bagian 7, Matrix #71; addendum FEAT-QR-Cards-School bagian 2.3): field yang diizinkan
// kini `name`, `kecamatan`, `kabupaten`; request wajib memuat SEKURANG-KURANGNYA salah satunya. Pengecekan itu
// memakai array_key_exists pada input (withValidator), BUKAN required_without: validator Laravel menganggap
// `kecamatan: null` sebagai "tidak ada", sehingga request hapus-nilai `{ "kecamatan": null }` akan ditolak.
// `premium_until` TIDAK boleh ditambahkan ke $allowed (hanya lewat PATCH /schools/{id}/premium, FEAT-PREM-001).
// Field lain (address, logo, id, teachers_count, ...) DITOLAK 422 eksplisit (code: protected_field),
// bukan silent-drop — pola UpdateStudentRequest (Matrix #11). Aturan `name` mengikuti CreateSchoolRequest:
// max:150 (F-09, = schools.name varchar(150)) dan unique (F-11) dengan ignore id sekolah sendiri,
// sehingga mengirim nama yang sama dengan nama sekarang tidak dianggap duplikat.

class UpdateSchoolRequest extends FormRequest
{
    protected array $allowed = ['name', 'kecamatan', 'kabupaten'];

    // Key teknis method-spoofing, bukan field data (F-46).
    protected array $ignored = ['_method'];

    public function authorize(): bool
    {
        return true; // otorisasi role sudah dihandle middleware jwt+role
    }

    public function rules(): array
    {
        return [
            // `sometimes`: name boleh tidak dikirim (cukup kecamatan/kabupaten); bila dikirim tetap wajib terisi
            // (name: null atau "" -> 422), jadi nama tidak bisa dikosongkan.
            'name' => [
                'sometimes', 'required', 'string', 'max:150',
                Rule::unique('schools', 'name')->ignore((int) $this->route('id')),
            ],
            // null dan "" (diubah middleware menjadi null) berarti hapus nilai.
            'kecamatan' => ['nullable', 'string', 'max:100'],
            'kabupaten' => ['nullable', 'string', 'max:100'],
        ];
    }

    // "Minimal salah satu dari name, kecamatan, kabupaten wajib ada". array_key_exists, bukan required_without.
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $input = $this->all();

            foreach ($this->allowed as $field) {
                if (array_key_exists($field, $input)) {
                    return;
                }
            }

            $validator->errors()->add('name', 'Sedikitnya salah satu dari name, kecamatan, atau kabupaten wajib dikirim.');
        });
    }

    protected function prepareForValidation(): void
    {
        $details = [];

        foreach (array_keys($this->all()) as $field) {
            if (in_array($field, $this->ignored, true)) {
                continue;
            }

            if (!in_array($field, $this->allowed, true)) {
                $details[] = [
                    'field'   => $field,
                    'reason'  => 'protected_field',
                    'message' => "{$field} tidak dapat diubah melalui endpoint ini",
                ];
            }
        }

        if ($details !== []) {
            throw new ApiException('protected_field', 422, $details[0]['message'], $details);
        }
    }
}
