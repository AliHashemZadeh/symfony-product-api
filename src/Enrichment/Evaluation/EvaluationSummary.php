<?php

namespace App\Enrichment\Evaluation;

final readonly class EvaluationSummary
{
    /**
     * @param int $judged     cases with a right or wrong answer (invalid output included)
     * @param int $comparable judged answers that had a human description to copy
     */
    public function __construct(
        public int $judged,
        public int $categoryPassed,
        public int $tagsPassed,
        public int $invalid,
        public int $copied,
        public int $comparable,
        public int $notScored,
    ) {
    }
}
