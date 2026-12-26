<?php

namespace App\Enrichment\Evaluation;

use App\Enrichment\EnrichmentResult;

final readonly class CaseScore
{
    /**
     * @param bool|null $copied null when there is nothing to compare
     */
    public function __construct(
        public EvaluationCase $case,
        public CaseStatus $status,
        public ?EnrichmentResult $result = null,
        public bool $categoryPassed = false,
        public bool $tagsPassed = false,
        public ?bool $copied = null,
        public ?string $error = null,
    ) {
    }
}
