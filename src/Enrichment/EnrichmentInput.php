<?php

namespace App\Enrichment;

final readonly class EnrichmentInput
{
    public function __construct(
        public int $productId,
        public string $name,
        public ?string $description = null,
    ) {
    }
}
