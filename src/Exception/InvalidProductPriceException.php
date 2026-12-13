<?php

namespace App\Exception;

class InvalidProductPriceException extends \RuntimeException
{
    public function __construct(?int $productId)
    {
        parent::__construct(sprintf('Product id %d has no valid price.', $productId));
    }
}
