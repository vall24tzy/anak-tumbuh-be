<?php

namespace App\Http\Controllers\V1\Payment;

use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentWebhookService;
use App\Traits\ApiResponseTraits;
use Illuminate\Http\Request;

// FEAT-PAY-002 (Contract Payment 7.1; Matrix #82). PUBLIK, tanpa JWT: penyedia, bukan pengguna, yang memanggil;
// keamanan hanya dari verifikasi tanda tangan di adapter. Controller tipis: aturan di PaymentWebhookService.
// Body MENTAH (bukan hasil parse) diteruskan ke adapter untuk verifikasi.

class PaymentWebhookController extends Controller
{
    use ApiResponseTraits;

    public function __construct(protected PaymentWebhookService $service) {}

    public function handle(Request $request)
    {
        // Batas ukuran diperiksa sebelum body dibaca (header) dan sebelum verifikasi tanda tangan (isi).
        $declared = $request->header('Content-Length');

        if ($declared !== null && ctype_digit((string) $declared)) {
            $this->service->assertBodySize((int) $declared);
        }

        $outcome = $this->service->handle($request->getContent(), $request->headers->all());

        return $this->successResponse(['outcome' => $outcome]);
    }
}
