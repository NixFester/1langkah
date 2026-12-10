<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientEntitlementException extends RuntimeException
{
    public function __construct(string $message = 'Saldo token tidak mencukupi dan belum ada paket tahunan aktif.')
    {
        parent::__construct($message);
    }
}
