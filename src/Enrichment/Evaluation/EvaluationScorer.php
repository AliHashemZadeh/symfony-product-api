<?php

namespace App\Enrichment\Evaluation;

use App\Enrichment\EnrichmentResult;

final class EvaluationScorer
{
    public function scored(EvaluationCase $case, EnrichmentResult $result): CaseScore
    {
        $expected = array_map(self::normaliseTag(...), $case->expectedTagsAny);
        $got = array_map(self::normaliseTag(...), $result->tags);

        return new CaseScore(
            $case,
            CaseStatus::Scored,
            $result,
            categoryPassed: $result->category === $case->expectedCategory,
            tagsPassed: [] !== array_intersect($got, $expected),
            copied: null === $case->description ? null : $this->isCopy($case, $case->description, $result->description),
        );
    }

    public function invalidOutput(EvaluationCase $case, string $error): CaseScore
    {
        return new CaseScore($case, CaseStatus::InvalidOutput, error: $error);
    }

    public function notScored(EvaluationCase $case, string $error): CaseScore
    {
        return new CaseScore($case, CaseStatus::NotScored, error: $error);
    }

    /**
     * @param list<CaseScore> $scores
     */
    public function summarise(array $scores): EvaluationSummary
    {
        $judged = $categoryPassed = $tagsPassed = $invalid = $copied = $comparable = $notScored = 0;

        foreach ($scores as $score) {
            if (CaseStatus::NotScored === $score->status) {
                ++$notScored;
                continue;
            }

            ++$judged;
            $categoryPassed += (int) $score->categoryPassed;
            $tagsPassed += (int) $score->tagsPassed;
            $invalid += (int) (CaseStatus::InvalidOutput === $score->status);
            $comparable += (int) (null !== $score->copied);
            $copied += (int) (true === $score->copied);
        }

        return new EvaluationSummary($judged, $categoryPassed, $tagsPassed, $invalid, $copied, $comparable, $notScored);
    }

    public static function normaliseTag(string $tag): string
    {
        return trim((string) preg_replace('/[\s\-]+/u', ' ', mb_strtolower($tag)));
    }

    // Whole-text copies only: the description, or the name followed by the description.
    private function isCopy(EvaluationCase $case, string $description, string $generated): bool
    {
        return \in_array($this->normaliseText($generated), [
            $this->normaliseText($description),
            $this->normaliseText($case->name.' '.$description),
        ], true);
    }

    // Ignores case, punctuation, symbols and whitespace.
    private function normaliseText(string $text): string
    {
        $text = (string) preg_replace('/[\p{P}\p{S}]+/u', ' ', mb_strtolower($text));

        return trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', $text));
    }
}
