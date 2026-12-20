<?php

namespace App\Service;

use DateTimeZone;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Daily cap on LLM call attempts, kept in MySQL (survives deploys, no extra service).
 * Call tryAcquire() before every attempt, retries included. Cap 0 is a kill switch.
 */
class DailyCallCap
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
        private readonly int $cap,
    ) {
    }

    public function tryAcquire(): bool
    {
        if ($this->cap <= 0) {
            return false;
        }

        // UTC day computed in PHP: no dependence on the MySQL session time zone.
        $day = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');

        // ON DUPLICATE KEY (not INSERT IGNORE): IGNORE would also swallow other errors.
        $this->connection->executeStatement(
            'INSERT INTO llm_usage_daily (day, calls) VALUES (:day, 0) ON DUPLICATE KEY UPDATE calls = calls',
            ['day' => $day],
        );

        // Atomic increment under the cap; the affected-row count is the only signal.
        $affected = $this->connection->executeStatement(
            'UPDATE llm_usage_daily SET calls = calls + 1 WHERE day = :day AND calls < :cap',
            ['day' => $day, 'cap' => $this->cap],
        );

        return $affected === 1;
    }
}
