<?php

namespace App\Services\Payment\Exceptions;

use RuntimeException;

/** Tanda tangan webhook salah, hilang, atau rahasia tidak terisi (dipakai FEAT-PAY-002: 401 invalid_signature). */
class InvalidWebhookSignatureException extends RuntimeException {}
