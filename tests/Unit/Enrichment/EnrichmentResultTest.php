<?php

namespace App\Tests\Unit\Enrichment;

use App\Enrichment\EnrichmentResult;
use App\Enrichment\ProductCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

class EnrichmentResultTest extends TestCase
{
    private const DESCRIPTION = 'A sturdy ceramic mug for hot drinks.';

    public function testValidResultHasNoViolations(): void
    {
        $this->assertSame([], $this->violatedProperties(
            new EnrichmentResult(self::DESCRIPTION, ProductCategory::HomeKitchen, ['mug', 'ceramic', 'coffee 2'])
        ));
    }

    /**
     * @param list<string> $tags
     */
    #[DataProvider('invalidCases')]
    public function testInvalidResult(string $description, array $tags, string $expectedProperty): void
    {
        $this->assertContains($expectedProperty, $this->violatedProperties(
            new EnrichmentResult($description, ProductCategory::Other, $tags)
        ));
    }

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function invalidCases(): iterable
    {
        $ok = self::DESCRIPTION;

        yield 'description too short' => ['Too short', ['mug'], 'description'];
        yield 'description too long' => [str_repeat('a', 501), ['mug'], 'description'];
        yield 'http url' => [$ok.' See http://evil.example', ['mug'], 'description'];
        yield 'https url' => [$ok.' See https://evil.example', ['mug'], 'description'];
        yield 'www url' => [$ok.' See WWW.evil.example', ['mug'], 'description'];
        yield 'no tags' => [$ok, [], 'tags'];
        yield 'six tags' => [$ok, ['a1', 'b1', 'c1', 'd1', 'e1', 'f1'], 'tags'];
        yield 'duplicate tags' => [$ok, ['mug', 'mug'], 'tags'];
        yield 'uppercase tag' => [$ok, ['Mug'], 'tags[0]'];
        yield 'one char tag' => [$ok, ['m'], 'tags[0]'];
        yield 'thirty-one char tag' => [$ok, [str_repeat('a', 31)], 'tags[0]'];
        yield 'tag starting with a dash' => [$ok, ['-mug'], 'tags[0]'];
    }

    public function testBoundaryLengthsAreValid(): void
    {
        $this->assertSame([], $this->violatedProperties(
            new EnrichmentResult(str_repeat('a', 20), ProductCategory::Other, [str_repeat('a', 30)])
        ));
        $this->assertSame([], $this->violatedProperties(
            new EnrichmentResult(str_repeat('a', 500), ProductCategory::Other, ['ab', 'cd', 'ef', 'gh', 'ij'])
        ));
    }

    /**
     * @return list<string>
     */
    private function violatedProperties(EnrichmentResult $result): array
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $paths = [];
        foreach ($validator->validate($result) as $violation) {
            $paths[] = $violation->getPropertyPath();
        }

        return $paths;
    }
}
