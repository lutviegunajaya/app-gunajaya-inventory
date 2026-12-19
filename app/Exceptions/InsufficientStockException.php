<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientStockException extends RuntimeException
{
    public function __construct(
        public readonly string $sku,
        public readonly int $available = 0,
        public readonly int $requested = 0,
        ?string $message = null,
    ) {
        parent::__construct(
            $message ?? "Stok tersedia untuk SKU {$sku} tidak mencukupi (tersedia: {$available}, diminta: {$requested})."
        );
    }
}
