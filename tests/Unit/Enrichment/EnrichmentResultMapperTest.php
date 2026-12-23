<?php

namespace App\Tests\Unit\Enrichment;

use App\Enrichment\EnrichmentResult;
use App\Enrichment\EnrichmentResultMapper;
use App\Enrichment\ProductCategory;
use App\Exception\InvalidEnrichmentOutputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

class EnrichmentResultMapperTest extends TestCase
{
    private const DESCRIPTION = 'A sturdy ceramic mug for hot drinks.';

    public function testTrimsLowercasesAndDeduplicatesTags(): void
    {
        $result = $this->map(['description' => '  '.self::DESCRIPTION."\n", 'tags' => [' Mug ', 'mug', 'CERAMIC', "coffee cup\n"]]);

        $this->assertEquals(
            new EnrichmentResult(self::DESCRIPTION, ProductCategory::HomeKitchen, ['mug', 'ceramic', 'coffee cup']),
            $result,
        );
    }

    public function testNormalisationRunsBeforeTheTagCountLimit(): void
    {
        $result = $this->map(['tags' => ['aa', 'AA', 'bb', 'cc', 'dd', 'ee']]);

        $this->assertSame(['aa', 'bb', 'cc', 'dd', 'ee'], $result->tags);
    }

    public function testEmptyTagsAreDropped(): void
    {
        $this->assertSame(['mug'], $this->map(['tags' => ['', '   ', 'mug']])->tags);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('invalidOutputs')]
    public function testInvalidOutput(array $overrides): void
    {
        $this->expectException(InvalidEnrichmentOutputException::class);

        $this->map($overrides);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidOutputs(): iterable
    {
        yield 'unknown category' => [['category' => 'weapons']];
        yield 'category with wrong case' => [['category' => 'Home_Kitchen']];
        yield 'only empty tags' => [['tags' => ['', '  ']]];
        yield 'accented tag' => [['tags' => ['café']]];
        yield 'six distinct tags' => [['tags' => ['aa', 'bb', 'cc', 'dd', 'ee', 'ff']]];
        yield 'tag not a string' => [['tags' => ['mug', 5]]];
        yield 'tags not a list' => [['tags' => ['first' => 'mug']]];
        yield 'tags not an array' => [['tags' => 'mug']];
        yield 'missing description' => [['description' => null]];
        yield 'description not a string' => [['description' => 42]];
        yield 'description too short after trim' => [['description' => '   short                    ']];
        yield 'missing category' => [['category' => null]];
    }

    #[DataProvider('notAnObject')]
    public function testTextThatIsNotTheExpectedJson(string $json): void
    {
        $this->expectException(InvalidEnrichmentOutputException::class);

        $this->mapper()->map($json);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notAnObject(): iterable
    {
        yield 'empty string' => [''];
        yield 'not JSON' => ['Sure! Here is the data.'];
        yield 'cut JSON' => ['{"description": "A mu'];
        yield 'fenced JSON' => ["```json\n{}\n```"];
        yield 'null' => ['null'];
        yield 'string' => ['"mug"'];
        yield 'list' => ['[]'];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function map(array $overrides): EnrichmentResult
    {
        return $this->mapper()->map(json_encode($overrides + [
            'description' => self::DESCRIPTION,
            'category' => 'home_kitchen',
            'tags' => ['mug'],
        ], \JSON_THROW_ON_ERROR));
    }

    private function mapper(): EnrichmentResultMapper
    {
        return new EnrichmentResultMapper(Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator());
    }
}
