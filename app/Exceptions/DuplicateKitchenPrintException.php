<?php

namespace App\Exceptions;

use App\Models\Order;

class DuplicateKitchenPrintException extends \RuntimeException
{
    public function __construct(
        string $message = 'Pesanan ini sudah dicetak ke dapur. Gunakan Cetak Ulang.',
        public readonly ?Order $order = null,
        int $code = 409,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
