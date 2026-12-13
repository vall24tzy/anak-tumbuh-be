<?php

namespace App\Http\Requests\Student;

use Illuminate\Validation\Rule;

// FEAT-ADMIN-004 (K2; addendum Contract Student-Import-AllOrNothing bagian 6): GET /students. Konvensi umum (page,
// per_page <= 100, 422 bila di luar batas) tetap dari PaginatedListRequest. Query baru HANYA divalidasi dan diteruskan
// untuk Super Admin: school_id, rombel_id (harus ada), q (2 sampai 100 karakter), premium (active atau inactive).
// Untuk Headmaster, Teacher, dan Student parameter baru TIDAK divalidasi dan TIDAK ikut validated() (diabaikan,
// termasuk bila nilainya sampah), sehingga hasil mereka tidak berubah.
// Keputusan teknis: `q` kosong (`?q=`) termasuk nilai tidak valid (422), konsisten dengan batas minimum 2 karakter;
// klien cukup tidak mengirim parameter itu.

class ListStudentsRequest extends PaginatedListRequest
{
    public function rules(): array
    {
        $rules = parent::rules();

        if (auth('api')->user()?->role !== 'super_admin') {
            return $rules;
        }

        return $rules + [
            'school_id' => ['sometimes', 'integer', 'min:1', 'exists:schools,id'],
            'rombel_id' => ['sometimes', 'integer', 'min:1', 'exists:rombels,id'],
            'q'         => ['sometimes', 'string', 'min:2', 'max:100'],
            'premium'   => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
