<?php

namespace App\Tests\Unit\Enrichment\Evaluation;

use App\Enrichment\EnrichmentResult;
use App\Enrichment\Evaluation\CaseStatus;
use App\Enrichment\Evaluation\EvaluationCase;
use App\Enrichment\Evaluation\EvaluationScorer;
use App\Enrichment\ProductCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EvaluationScorerTest extends TestCase
{
    private const HUMAN = 'Burr grinder, with 30 settings for espresso.';

    public function testMatchingCategoryAndOneAcceptableTagPass(): void
    {
        $score = (new EvaluationScorer())->scored($this->case(), $this->answer(tags: ['steel', 'coffee grinder']));

        $this->assertSame(CaseStatus::Scored, $score->status);
        $this->assertTrue($score->categoryPassed);
        $this->assertTrue($score->tagsPassed);
    }

    public function testWrongCategoryAndNoAcceptableTagFail(): void
    {
        $score = (new EvaluationScorer())->scored($this->case(), $this->answer(category: ProductCategory::Electronics, tags: ['coffee', 'grinders']));

        $this->assertFalse($score->categoryPassed);
        $this->assertFalse($score->tagsPassed);
    }

    #[DataProvider('tagSpellings')]
    public function testTagsAreNormalisedOnBothSides(string $expected, string $got): void
    {
        $case = new EvaluationCase('Shirt', null, ProductCategory::Clothing, [$expected]);

        $this->assertTrue((new EvaluationScorer())->scored($case, $this->answer(tags: [$got]))->tagsPassed);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function tagSpellings(): iterable
    {
        yield 'hyphen in the answer' => ['t shirt', 't-shirt'];
        yield 'hyphen in the fixture' => ['t-shirt', 't shirt'];
        yield 'case' => ['T Shirt', 't shirt'];
        yield 'extra spaces' => ['t shirt', 't   shirt'];
    }

    #[DataProvider('copies')]
    public function testCopiedDescriptionIsDetected(string $generated): void
    {
        $score = (new EvaluationScorer())->scored($this->case(), $this->answer(description: $generated));

        $this->assertTrue($score->copied);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function copies(): iterable
    {
        yield 'exact' => [self::HUMAN];
        yield 'case, punctuation and spacing' => ["  BURR grinder with 30   settings\nfor espresso!! "];
        yield 'name followed by description' => ['Espresso Grinder. Burr grinder, with 30 settings for espresso.'];
        yield 'name and description joined by a dash' => ['espresso grinder — burr grinder with 30 settings for espresso'];
    }

    #[DataProvider('nonCopies')]
    public function testOwnWordingIsNotACopy(string $generated): void
    {
        $score = (new EvaluationScorer())->scored($this->case(), $this->answer(description: $generated));

        $this->assertFalse($score->copied);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonCopies(): iterable
    {
        yield 'rewritten' => ['An espresso grinder with burrs and 30 settings.'];
        yield 'copy with an addition' => [self::HUMAN.' Easy to clean.'];
        yield 'description followed by name' => [self::HUMAN.' Espresso Grinder'];
    }

    public function testNothingIsComparedWithoutAHumanDescription(): void
    {
        $case = new EvaluationCase('Espresso Grinder', null, ProductCategory::HomeKitchen, ['grinder']);

        $this->assertNull((new EvaluationScorer())->scored($case, $this->answer())->copied);
    }

    public function testSummaryCountsInvalidAsWrongAndLeavesOutNotScored(): void
    {
        $scorer = new EvaluationScorer();
        $without = new EvaluationCase('Mug', null, ProductCategory::HomeKitchen, ['grinder']);

        $summary = $scorer->summarise([
            $scorer->scored($this->case(), $this->answer(description: self::HUMAN)),
            $scorer->scored($this->case(), $this->answer(category: ProductCategory::Other)),
            $scorer->scored($without, $this->answer(tags: ['cup'])),
            $scorer->invalidOutput($this->case(), 'bad output'),
            $scorer->notScored($this->case(), 'timeout'),
        ]);

        $this->assertSame(4, $summary->judged);
        $this->assertSame(2, $summary->categoryPassed);
        $this->assertSame(2, $summary->tagsPassed);
        $this->assertSame(1, $summary->invalid);
        $this->assertSame(1, $summary->copied);
        $this->assertSame(2, $summary->comparable);
        $this->assertSame(1, $summary->notScored);
    }

    private function case(): EvaluationCase
    {
        return new EvaluationCase('Espresso Grinder', self::HUMAN, ProductCategory::HomeKitchen, ['grinder', 'coffee grinder']);
    }

    /**
     * @param list<string> $tags
     */
    private function answer(
        string $description = 'A grinder that prepares coffee for espresso machines.',
        ProductCategory $category = ProductCategory::HomeKitchen,
        array $tags = ['grinder'],
    ): EnrichmentResult {
        return new EnrichmentResult($description, $category, $tags);
    }
}
