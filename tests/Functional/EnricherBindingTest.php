<?php

namespace App\Tests\Functional;

use App\Enrichment\ProductEnricherInterface;
use App\Tests\Support\FakeEnricher;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

// Guards "CI never calls the real Anthropic API": in the test env the interface
// must resolve to FakeEnricher.
class EnricherBindingTest extends KernelTestCase
{
    public function testInterfaceResolvesToFakeEnricherInTestEnv(): void
    {
        self::bootKernel();
        $container = static::getContainer();

        $enricher = $container->get(ProductEnricherInterface::class);

        $this->assertInstanceOf(FakeEnricher::class, $enricher);
        $this->assertSame($enricher, $container->get(FakeEnricher::class));
    }
}
