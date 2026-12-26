<?php

namespace App\Enrichment\Evaluation;

use App\Enrichment\EnrichmentInput;
use App\Enrichment\ProductEnricherInterface;
use App\Exception\EnrichmentPermanentException;
use App\Exception\EnrichmentTransientException;
use App\Exception\InvalidEnrichmentOutputException;
use App\Service\DailyCallCap;

// One paid call per case, each counted against the daily cap. No retries.
final class EvaluationRunner
{
    public function __construct(
        private readonly ProductEnricherInterface $enricher,
        private readonly DailyCallCap $cap,
        private readonly EvaluationScorer $scorer,
    ) {
    }

    /**
     * @param list<EvaluationCase>           $cases
     * @param \Closure(int, CaseScore): void $onScore called after each case, with its number
     */
    public function run(array $cases, \Closure $onScore): EvaluationRun
    {
        $scores = [];

        foreach ($cases as $index => $case) {
            $number = $index + 1;

            if (!$this->cap->tryAcquire()) {
                return new EvaluationRun($scores, \sprintf('The daily call cap was reached before case %d.', $number));
            }

            try {
                // There is no product row: the case number stands in for the id in the logs.
                $score = $this->scorer->scored($case, $this->enricher->enrich(new EnrichmentInput($number, $case->name, $case->description)));
            } catch (InvalidEnrichmentOutputException $e) {
                // Before its parent class: a bad answer is a wrong result, not a reason to stop.
                $score = $this->scorer->invalidOutput($case, $e->getMessage());
            } catch (EnrichmentTransientException $e) {
                $score = $this->scorer->notScored($case, $e->getMessage());
            } catch (EnrichmentPermanentException $e) {
                return new EvaluationRun($scores, \sprintf('Permanent error on case %d: %s', $number, $e->getMessage()));
            }

            $scores[] = $score;
            $onScore($number, $score);
        }

        return new EvaluationRun($scores);
    }
}
