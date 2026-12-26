<?php

namespace App\Enrichment\Evaluation;

final readonly class EvaluationRun
{
    /**
     * @param list<CaseScore> $scores
     * @param string|null     $stopReason set when the run ended before the last case
     */
    public function __construct(
        public array $scores,
        public ?string $stopReason = null,
    ) {
    }
}
