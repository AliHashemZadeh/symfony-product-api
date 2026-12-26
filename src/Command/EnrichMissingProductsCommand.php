<?php

namespace App\Command;

use App\Message\EnrichProduct;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

// Backfill: only queues messages, so the cap, retries and idempotency are those of
// EnrichProductHandler, and it runs where there is no API key.
#[AsCommand(name: 'app:products:enrich-missing', description: 'Queue enrichment for products that are not enriched yet')]
final class EnrichMissingProductsCommand
{
    private const MAX_LIMIT = 500;

    public function __construct(
        private readonly Connection $connection,
        private readonly MessageBusInterface $bus,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        // A string, so that "1.5" or "abc" is rejected instead of cast to an int.
        #[Option(description: 'How many products to queue, 1 to 500')]
        string $limit = '20',
    ): int {
        if (preg_match('/^[1-9][0-9]{0,2}$/D', $limit) !== 1 || (int) $limit > self::MAX_LIMIT) {
            $io->error(sprintf('--limit must be a whole number from 1 to %d.', self::MAX_LIMIT));

            return Command::INVALID;
        }

        $ids = $this->connection->fetchFirstColumn(
            'SELECT id FROM product WHERE enriched_at IS NULL ORDER BY id LIMIT :limit',
            ['limit' => (int) $limit],
            ['limit' => ParameterType::INTEGER],
        );

        $dispatched = 0;

        foreach ($ids as $id) {
            try {
                $this->bus->dispatch(new EnrichProduct((int) $id));
            } catch (\Throwable $e) {
                $io->error(sprintf(
                    'Dispatched %d of %d before the failure (product %d): %s: %s',
                    $dispatched,
                    count($ids),
                    $id,
                    $e::class,
                    $e->getMessage(),
                ));

                return Command::FAILURE;
            }

            ++$dispatched;
        }

        $io->writeln(sprintf('Dispatched %d product(s) for enrichment.', $dispatched));
        $io->writeln('The daily call cap applies when the messages are handled. Products over the cap stay unenriched: run this again the next day.');

        return Command::SUCCESS;
    }
}
