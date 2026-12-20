<?php

namespace App\Tests\Unit\Enrichment;

use App\Exception\EnrichmentPermanentException;
use App\Exception\EnrichmentTransientException;
use App\Exception\InvalidEnrichmentOutputException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Exception\RecoverableExceptionInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableExceptionInterface;

// Messenger retries RecoverableExceptionInterface past max_retries, and
// UnrecoverableExceptionInterface belongs to the handler, not the domain.
class EnrichmentExceptionsTest extends TestCase
{
    public function testTransientIsAPlainRuntimeException(): void
    {
        $e = new EnrichmentTransientException();

        $this->assertInstanceOf(\RuntimeException::class, $e);
        $this->assertNotContains(RecoverableExceptionInterface::class, class_implements($e));
        $this->assertNotContains(UnrecoverableExceptionInterface::class, class_implements($e));
    }

    public function testPermanentIsAPlainRuntimeException(): void
    {
        $e = new EnrichmentPermanentException();

        $this->assertInstanceOf(\RuntimeException::class, $e);
        $this->assertNotContains(UnrecoverableExceptionInterface::class, class_implements($e));
        $this->assertNotContains(RecoverableExceptionInterface::class, class_implements($e));
    }

    public function testInvalidOutputIsPermanent(): void
    {
        $e = new InvalidEnrichmentOutputException();

        $this->assertInstanceOf(EnrichmentPermanentException::class, $e);
        $this->assertNotContains(UnrecoverableExceptionInterface::class, class_implements($e));
    }
}
