<?php

namespace App\Enrichment;

use App\Exception\InvalidEnrichmentOutputException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

// Turns the model's JSON text into a validated EnrichmentResult. Exception messages
// never quote the model's output, which product names can influence.
final class EnrichmentResultMapper
{
    public function __construct(private readonly ValidatorInterface $validator)
    {
    }

    /**
     * @throws InvalidEnrichmentOutputException
     */
    public function map(string $json): EnrichmentResult
    {
        try {
            $data = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidEnrichmentOutputException('The model did not return valid JSON.');
        }

        if (!\is_array($data)
            || !\is_string($data['description'] ?? null)
            || !\is_string($data['category'] ?? null)
            || !\is_array($data['tags'] ?? null)
            || !array_is_list($data['tags'])
        ) {
            throw new InvalidEnrichmentOutputException('The model output does not have the expected shape.');
        }

        $category = ProductCategory::tryFrom($data['category'])
            ?? throw new InvalidEnrichmentOutputException('The model returned an unknown category.');

        $result = new EnrichmentResult(trim($data['description']), $category, $this->normaliseTags($data['tags']));

        $invalid = [];
        foreach ($this->validator->validate($result) as $violation) {
            $invalid[] = $violation->getPropertyPath();
        }

        if ([] !== $invalid) {
            throw new InvalidEnrichmentOutputException(\sprintf('The model output failed validation: %s.', implode(', ', array_unique($invalid))));
        }

        return $result;
    }

    /**
     * Empty tags are dropped here because the Regex constraint accepts ''.
     *
     * @param list<mixed> $tags
     *
     * @return list<string>
     */
    private function normaliseTags(array $tags): array
    {
        $normalised = [];
        foreach ($tags as $tag) {
            if (!\is_string($tag)) {
                throw new InvalidEnrichmentOutputException('The model returned a tag that is not a string.');
            }

            $tag = mb_strtolower(trim($tag));
            if ('' !== $tag) {
                $normalised[] = $tag;
            }
        }

        return array_values(array_unique($normalised));
    }
}
