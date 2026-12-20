<?php

namespace App\Enrichment;

use Symfony\Component\Validator\Constraints as Assert;

// Validated server-side (Symfony Validator), not through the JSON schema sent to
// the model. Lowercasing and deduplicating tags is the enricher's job, before validation.
final readonly class EnrichmentResult
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        #[Assert\Length(min: 20, max: 500)]
        #[Assert\Regex(pattern: '~https?://|www\.~i', match: false, message: 'The description must not contain URLs.')]
        public string $description,

        public ProductCategory $category,

        #[Assert\Count(min: 1, max: 5)]
        #[Assert\Unique]
        #[Assert\All([new Assert\Regex(pattern: '/^[a-z0-9][a-z0-9 \-]{1,29}$/')])]
        public array $tags,
    ) {
    }
}
