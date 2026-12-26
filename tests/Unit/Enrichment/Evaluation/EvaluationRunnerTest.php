<?php

namespace App\Tests\Unit\Enrichment\Evaluation;

use App\Enrichment\EnrichmentInput;
use App\Enrichment\Evaluation\CaseScore;
use App\Enrichment\Evaluation\CaseStatus;
use App\Enrichment\Evaluation\EvaluationCase;
use App\Enrichment\Evaluation\EvaluationRun;
use App\Enrichment\Evaluation\EvaluationRunner;
use App\Enrichment\Evaluation\EvaluationScorer;
use App\Enrichment\ProductCategory;
use App\Exception\EnrichmentPermanentException;
use App\Exception\EnrichmentTransientException;
use App\Exception\InvalidEnrichmentOutputException;
use App\Service\DailyCallCap;
use App\Tests\Support\FakeEnricher;
use PHPUnit\Framework\TestCase;

class EvaluationRunnerTest extends TestCase
{
    private FakeEnricher $enricher;

    /** @var list<int> */
    private array $reported = [];

    protected function setUp(): void
    {
        $this->enricher = new FakeEnricher();
    }

    public function testEveryCaseIsCalledOnceWithOneCapSlotEach(): void
    {
        $cap = $this->createMock(DailyCallCap::class);
        $cap->expects($this->exactly(3))->method('tryAcquire')->willReturn(true);
        $inputs = [];
        $this->enricher->onEnrich(function (EnrichmentInput $input) use (&$inputs): void {
            $inputs[] = [$input->productId, $input->name, $input->description];
        });

        $run = $this->runCases($cap);

        $this->assertNull($run->stopReason);
        $this->assertCount(3, $run->scores);
        $this->assertSame([1, 2, 3], $this->reported);
        $this->assertSame([[1, 'First', 'Described.'], [2, 'Second', null], [3, 'Third', null]], $inputs);
    }

    public function testInvalidOutputIsAWrongResultAndTheRunContinues(): void
    {
        $this->enricher->willThrow(new InvalidEnrichmentOutputException('bad output'));

        $run = $this->runCases($this->openCap());

        $this->assertNull($run->stopReason);
        $this->assertSame(3, $this->enricher->calls());
        $this->assertSame([CaseStatus::InvalidOutput, CaseStatus::InvalidOutput, CaseStatus::InvalidOutput], $this->statuses($run));
    }

    public function testTransientErrorIsNotScoredAndNotRetried(): void
    {
        $this->enricher->willThrow(new EnrichmentTransientException('HTTP 529'));

        $run = $this->runCases($this->openCap());

        $this->assertNull($run->stopReason);
        $this->assertSame(3, $this->enricher->calls());
        $this->assertSame([CaseStatus::NotScored, CaseStatus::NotScored, CaseStatus::NotScored], $this->statuses($run));
    }

    public function testOtherPermanentErrorStopsTheRunAndKeepsEarlierScores(): void
    {
        $this->enricher->onEnrich(function (EnrichmentInput $input): void {
            if (2 === $input->productId) {
                throw new EnrichmentPermanentException('HTTP 401');
            }
        });

        $run = $this->runCases($this->openCap());

        $this->assertSame('Permanent error on case 2: HTTP 401', $run->stopReason);
        $this->assertSame(2, $this->enricher->calls());
        $this->assertSame([CaseStatus::Scored], $this->statuses($run));
    }

    public function testReachedCapStopsTheRunWithoutAnotherCall(): void
    {
        $cap = $this->createStub(DailyCallCap::class);
        $cap->method('tryAcquire')->willReturn(true, false);

        $run = $this->runCases($cap);

        $this->assertSame('The daily call cap was reached before case 2.', $run->stopReason);
        $this->assertSame(1, $this->enricher->calls());
        $this->assertCount(1, $run->scores);
    }

    private function openCap(): DailyCallCap
    {
        $cap = $this->createStub(DailyCallCap::class);
        $cap->method('tryAcquire')->willReturn(true);

        return $cap;
    }

    private function runCases(DailyCallCap $cap): EvaluationRun
    {
        $cases = [
            new EvaluationCase('First', 'Described.', ProductCategory::Other, ['fake']),
            new EvaluationCase('Second', null, ProductCategory::Other, ['fake']),
            new EvaluationCase('Third', null, ProductCategory::Other, ['fake']),
        ];

        return (new EvaluationRunner($this->enricher, $cap, new EvaluationScorer()))
            ->run($cases, function (int $number, CaseScore $score): void {
                $this->reported[] = $number;
            });
    }

    /**
     * @return list<CaseStatus>
     */
    private function statuses(EvaluationRun $run): array
    {
        return array_map(static fn (CaseScore $score): CaseStatus => $score->status, $run->scores);
    }
}
