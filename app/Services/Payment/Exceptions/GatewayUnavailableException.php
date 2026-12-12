<?php

namespace App\Services\Payment\Exceptions;

use RuntimeException;

/** Kegagalan SEMENTARA atau tidak pasti (timeout, 5xx, jaringan, 401, 403, 429). Pesanan tetap pending tanpa payment_url, POST menjawab 502 dan dipulihkan POST berikutnya (idempoten). */
class GatewayUnavailableException extends RuntimeException {}
