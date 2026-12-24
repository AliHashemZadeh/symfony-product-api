<?php

namespace App\Tests\Support;

use App\Enrichment\EnrichmentInput;
use App\Enrichment\EnrichmentResult;
use App\Enrichment\ProductCategory;
use App\Enrichment\ProductEnricherInterface;

// Test double bound to ProductEnricherInterface in the test env only (config/services_test.yaml),
// so CI never reaches the real API. Lives in tests/ so it never ships in the prod image.
final class FakeEnricher implements ProductEnricherInterface
{
    private ?EnrichmentResult $result = null;
    private ?\Throwable $exception = null;
    private int $calls = 0;
    private ?\Closure $onEnrich = null;

    public function enrich(EnrichmentInput $input): EnrichmentResult
    {
        ++$this->calls;

        if (null !== $this->onEnrich) {
            ($this->onEnrich)($input);
        }

        if (null !== $this->exception) {
            throw $this->exception;
        }

        return $this->result ?? self::defaultResult();
    }

    public function willReturn(EnrichmentResult $result): self
    {
        $this->result = $result;
        $this->exception = null;

        return $this;
    }

    public function willThrow(\Throwable $exception): self
    {
        $this->exception = $exception;

        return $this;
    }

    /**
     * Runs during every call, so a test can look around (or change the row) mid-call.
     */
    public function onEnrich(\Closure $callback): self
    {
        $this->onEnrich = $callback;

        return $this;
    }

    public function calls(): int
    {
        return $this->calls;
    }

    public static function defaultResult(): EnrichmentResult
    {
        return new EnrichmentResult(
            'A fixed, valid description produced by the fake enricher.',
            ProductCategory::Other,
            ['fake', 'test'],
        );
    }
}
