<?php

namespace App\Message;

// A command, not an event, so the backfill can reuse it. Carries the id only:
// the handler reads the current row.
final class EnrichProduct
{
    public function __construct(
        private int $productId
    )
    {
    }

    public function getProductId(): int
    {
        return $this->productId;
    }
}
