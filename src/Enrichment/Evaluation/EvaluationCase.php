<?php

namespace App\Enrichment\Evaluation;

use App\Enrichment\ProductCategory;

// One fixed product with the answer expected for it, read from the fixture file.
final readonly class EvaluationCase
{
    // What a normalised model tag can look like; an expected tag outside this never matches.
    private const MATCHABLE_TAG = '/^[a-z0-9][a-z0-9 ]{1,29}$/D';

    /**
     * @param non-empty-list<string> $expectedTagsAny
     */
    public function __construct(
        public string $name,
        public ?string $description,
        public ProductCategory $expectedCategory,
        public array $expectedTagsAny,
    ) {
    }

    /**
     * Strict, so that a typo in the file stops the run before any paid call.
     *
     * @return non-empty-list<self>
     *
     * @throws \InvalidArgumentException
     */
    public static function listFromJson(string $json): array
    {
        try {
            $rows = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('The fixture file is not valid JSON: '.$e->getMessage());
        }

        if (!\is_array($rows) || !array_is_list($rows) || [] === $rows) {
            throw new \InvalidArgumentException('The fixture file must hold a non-empty list.');
        }

        $cases = [];
        $names = [];
        foreach ($rows as $index => $row) {
            $case = self::fromRow($index + 1, $row);

            $key = mb_strtolower(trim($case->name));
            if (isset($names[$key])) {
                throw new \InvalidArgumentException(\sprintf('Fixture %d: duplicate name.', $index + 1));
            }
            $names[$key] = true;

            $cases[] = $case;
        }

        return $cases;
    }

    private static function fromRow(int $number, mixed $row): self
    {
        $fail = static fn (string $reason): \InvalidArgumentException => new \InvalidArgumentException(\sprintf('Fixture %d: %s.', $number, $reason));

        if (!\is_array($row)) {
            throw $fail('not an object');
        }

        // A misspelled "description" would otherwise be silently left out.
        if ([] !== array_diff(array_keys($row), ['name', 'description', 'expected_category', 'expected_tags_any'])) {
            throw $fail('unknown key');
        }

        $name = $row['name'] ?? null;
        if (!\is_string($name) || '' === trim($name)) {
            throw $fail('missing name');
        }

        $description = $row['description'] ?? null;
        if (null !== $description && (!\is_string($description) || '' === trim($description))) {
            throw $fail('description must be a non-empty string or absent');
        }

        $category = \is_string($row['expected_category'] ?? null) ? ProductCategory::tryFrom($row['expected_category']) : null;
        if (null === $category) {
            throw $fail('unknown category');
        }

        $tags = $row['expected_tags_any'] ?? null;
        if (!\is_array($tags) || !array_is_list($tags) || [] === $tags) {
            throw $fail('expected_tags_any must be a non-empty list');
        }

        $expected = [];
        foreach ($tags as $tag) {
            if (!\is_string($tag) || 1 !== preg_match(self::MATCHABLE_TAG, EvaluationScorer::normaliseTag($tag))) {
                throw $fail('a tag can never match a model tag');
            }
            $expected[] = $tag;
        }

        return new self($name, $description, $category, $expected);
    }
}
