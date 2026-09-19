<?php

namespace App\Exception;

class InsufficientStockException extends \RuntimeException
{
    public function __construct(
        private readonly int $productId,
        private readonly int $requestedQuantity,
    )
    {
        parent::__construct(
            sprintf('Insufficient stock for product id %d: requested %d units.', $productId, $requestedQuantity)
        );
    }
}
