<?php

namespace App\Services\Payment\Exceptions;

use RuntimeException;

/** Tanda tangan sah tetapi isi tidak dapat diterima adapter (mis. nominal bukan bilangan bulat, C-4). Pemetaan HTTP-nya ditentukan FEAT-PAY-002. */
class InvalidWebhookPayloadException extends RuntimeException {}
