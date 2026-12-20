<?php

namespace App\Tests\Functional;

use App\Service\DailyCallCap;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

class DailyCallCapTest extends KernelTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection = static::getContainer()->get('doctrine.dbal.default_connection');
    }

    public function testAllowsExactlyCapCallsThenRefuses(): void
    {
        $cap = new DailyCallCap($this->connection, new MockClock('2030-01-15 10:00:00 UTC'), 3);

        self::assertTrue($cap->tryAcquire());
        self::assertTrue($cap->tryAcquire());
        self::assertTrue($cap->tryAcquire());
        self::assertFalse($cap->tryAcquire());
        self::assertFalse($cap->tryAcquire());
        self::assertSame(3, $this->callsOn('2030-01-15'));
    }

    public function testCapZeroIsAKillSwitch(): void
    {
        $cap = new DailyCallCap($this->connection, new MockClock('2030-01-15 10:00:00 UTC'), 0);

        self::assertFalse($cap->tryAcquire());
        self::assertNull($this->callsOn('2030-01-15'));
    }

    public function testNewUtcDayResetsTheCounter(): void
    {
        $clock = new MockClock('2030-01-15 23:59:00 UTC');
        $cap = new DailyCallCap($this->connection, $clock, 1);

        self::assertTrue($cap->tryAcquire());
        self::assertFalse($cap->tryAcquire());

        $clock->modify('2030-01-16 00:00:01 UTC');

        self::assertTrue($cap->tryAcquire());
        self::assertFalse($cap->tryAcquire());
        self::assertSame(1, $this->callsOn('2030-01-15'));
        self::assertSame(1, $this->callsOn('2030-01-16'));
    }

    public function testDayIsComputedInUtcNotInTheClockTimeZone(): void
    {
        // 2030-01-16 01:30 in +03:00 is still 2030-01-15 22:30 UTC.
        $cap = new DailyCallCap($this->connection, new MockClock('2030-01-16 01:30:00 +03:00'), 1);

        self::assertTrue($cap->tryAcquire());
        self::assertSame(1, $this->callsOn('2030-01-15'));
        self::assertNull($this->callsOn('2030-01-16'));
    }

    private function callsOn(string $day): ?int
    {
        $calls = $this->connection->fetchOne('SELECT calls FROM llm_usage_daily WHERE day = ?', [$day]);

        return $calls === false ? null : (int) $calls;
    }
}
