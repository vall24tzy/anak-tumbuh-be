<?php

namespace App\Services\Payment\Exceptions;

use RuntimeException;

/** Penolakan PERMANEN penyedia atas pembuatan transaksi (4xx validasi atas transaksi itu). Pesanan menjadi failed (gateway_rejected), POST menjawab 422. */
class GatewayRejectedException extends RuntimeException {}
