<?php

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

// The command makes paid calls, so it exists in dev only. This never executes it.
class EvaluateCommandRegistrationTest extends KernelTestCase
{
    public function testEvaluateCommandIsNotRegisteredOutsideDev(): void
    {
        $application = new Application(self::bootKernel());

        $this->assertTrue($application->has('app:products:enrich-missing'));
        $this->assertFalse($application->has('app:enrichment:evaluate'));
    }
}
