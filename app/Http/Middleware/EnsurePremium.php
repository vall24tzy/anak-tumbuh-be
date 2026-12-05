<?php

namespace App\Http\Middleware;

use App\Services\Premium\PremiumResolver;
use App\Traits\ApiResponseTraits;
use Closure;
use Illuminate\Http\Request;

/**
 * FEAT-PREM-002 (DF-10..DF-15; addendum FEAT-Premium bagian 4; Matrix #75, #76): penegakan premium untuk fitur siswa.
 * Alias `premium`, dipasang SETELAH `jwt` dan `role:...` (urutan: JWT -> role -> premium -> validasi request).
 *
 * - Student NON-premium -> 403 dengan error.code = premium_required (terpisah dari `forbidden` supaya FE menampilkan layar
 *   terkunci, bukan galat). Student tanpa profil siswa dianggap non-premium (fail-closed).
 * - Role lain (Teacher pada ranking) melewati middleware ini tanpa perubahan.
 * - Status dibaca dari DATABASE lewat PremiumResolver pada tiap request (bukan klaim JWT), jadi perubahan premium
 *   berlaku pada request berikutnya tanpa login ulang.
 */
class EnsurePremium
{
    use ApiResponseTraits;

    public function __construct(protected PremiumResolver $premium) {}

    public function handle(Request $request, Closure $next)
    {
        $user = auth('api')->user();

        if ($user && $user->role === 'student') {
            $student = $user->student;
            $status = $student ? $this->premium->statusForStudent($student) : null;

            if (!$status?->isPremium) {
                return $this->errorResponse('Fitur ini hanya untuk siswa premium.', 403, [], 'premium_required');
            }
        }

        return $next($request);
    }
}
