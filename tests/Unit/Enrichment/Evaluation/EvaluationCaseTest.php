<?php

namespace App\Tests\Unit\Enrichment\Evaluation;

use App\Enrichment\Evaluation\EvaluationCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EvaluationCaseTest extends TestCase
{
    private const VALID = ['name' => 'Mug', 'expected_category' => 'home_kitchen', 'expected_tags_any' => ['mug']];

    // The loader rejects unknown categories and duplicate names, so loading checks both.
    public function testFixtureFileIsValidAndHasTwentyProducts(): void
    {
        $json = (string) file_get_contents(__DIR__.'/../../../Fixtures/enrichment_eval.json');

        $this->assertCount(20, EvaluationCase::listFromJson($json));
    }

    #[DataProvider('badFiles')]
    public function testBadFileIsRejected(string $json, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        EvaluationCase::listFromJson($json);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badFiles(): iterable
    {
        $rows = static fn (array ...$rows): string => json_encode($rows, \JSON_THROW_ON_ERROR);

        yield 'not JSON' => ['[', 'not valid JSON'];
        yield 'empty list' => ['[]', 'non-empty list'];
        yield 'no name' => [$rows(['name' => ' '] + self::VALID), 'missing name'];
        yield 'duplicate name' => [$rows(self::VALID, ['name' => 'MUG'] + self::VALID), 'duplicate name'];
        yield 'unknown category' => [$rows(['expected_category' => 'kitchen'] + self::VALID), 'unknown category'];
        yield 'misspelled key' => [$rows(['descripton' => 'A mug.'] + self::VALID), 'unknown key'];
        yield 'empty description' => [$rows(['description' => ''] + self::VALID), 'description'];
        yield 'no tags' => [$rows(['expected_tags_any' => []] + self::VALID), 'non-empty list'];
        yield 'unmatchable tag' => [$rows(['expected_tags_any' => ["chef's knife"]] + self::VALID), 'never match'];
    }
}
