<?php

namespace App\Http\Controllers\V1\Student;

use App\Http\Controllers\Controller;
use App\Services\Student\QrCardService;
use App\Traits\ApiResponseTraits;

// FEAT-QR-001 (DF-03 s/d DF-07, Matrix #70). POST /rombels/{rombel_id}/qr-cards: Teacher own active rombel.
// Tidak ada body dan tidak ada query; parameter apa pun diabaikan (tidak dibaca).
// qr_payload adalah kredensial login: JANGAN dicatat ke log dan jangan ditulis ke berkas (DF-03).

class QrCardController extends Controller
{
    use ApiResponseTraits;

    public function __construct(protected QrCardService $service) {}

    public function store(int $rombelId)
    {
        $result = $this->service->issueForRombel($rombelId);

        // no-store dipasang di sini (tidak ada middleware global). Symfony dapat menambahkan `private`.
        return $this->successResponse($result['data'], null, 200, $result['meta'])
            ->header('Cache-Control', 'no-store');
    }
}
