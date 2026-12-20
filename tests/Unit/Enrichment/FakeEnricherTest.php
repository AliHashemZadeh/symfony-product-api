<?php

namespace App\Tests\Unit\Enrichment;

use App\Enrichment\EnrichmentInput;
use App\Enrichment\EnrichmentResult;
use App\Enrichment\ProductCategory;
use App\Exception\EnrichmentTransientException;
use App\Tests\Support\FakeEnricher;
use PHPUnit\Framework\TestCase;

class FakeEnricherTest extends TestCase
{
    public function testReturnsDefaultResultAndCountsCalls(): void
    {
        $fake = new FakeEnricher();

        $result = $fake->enrich(new EnrichmentInput(1, 'Mug'));

        $this->assertEquals(FakeEnricher::defaultResult(), $result);
        $this->assertSame(1, $fake->calls());
    }

    public function testWillReturn(): void
    {
        $custom = new EnrichmentResult('A custom description that is long enough.', ProductCategory::Shoes, ['boots']);
        $fake = (new FakeEnricher())->willReturn($custom);

        $this->assertSame($custom, $fake->enrich(new EnrichmentInput(1, 'Boots')));
    }

    public function testWillThrowStillCountsTheCall(): void
    {
        $fake = (new FakeEnricher())->willThrow(new EnrichmentTransientException('429'));

        try {
            $fake->enrich(new EnrichmentInput(1, 'Mug'));
            $this->fail('Expected exception');
        } catch (EnrichmentTransientException) {
        }

        $this->assertSame(1, $fake->calls());
    }
}
