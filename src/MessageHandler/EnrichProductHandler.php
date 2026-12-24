<?php

namespace App\MessageHandler;

use App\Enrichment\EnrichmentInput;
use App\Enrichment\ProductEnricherInterface;
use App\Exception\EnrichmentPermanentException;
use App\Message\EnrichProduct;
use App\Service\DailyCallCap;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler]
final class EnrichProductHandler
{
    public function __construct(
        private readonly Connection $connection,
        private readonly DailyCallCap $dailyCallCap,
        private readonly ProductEnricherInterface $enricher,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(EnrichProduct $message): void
    {
        $productId = $message->getProductId();

        // DBAL, not the repository: the write below bypasses the ORM, so a loaded Product
        // would still show enriched_at = NULL and a redelivery would pay for another call.
        $product = $this->connection->fetchAssociative(
            'SELECT name, description, enriched_at FROM product WHERE id = :id',
            ['id' => $productId],
        );

        if ($product === false) {
            $this->logger->info('enrichment.product_missing', ['product_id' => $productId]);

            return;
        }

        // Before the cap, so duplicates use none of it.
        if ($product['enriched_at'] !== null) {
            $this->logger->info('enrichment.already_enriched', ['product_id' => $productId]);

            return;
        }

        if (!$this->dailyCallCap->tryAcquire()) {
            $this->logger->warning('enrichment.cap_reached', ['product_id' => $productId]);

            return;
        }

        // Transient and unknown exceptions are not caught: Messenger retries them.
        try {
            $result = $this->enricher->enrich(new EnrichmentInput($productId, $product['name'], $product['description']));
        } catch (EnrichmentPermanentException $e) {
            throw new UnrecoverableMessageHandlingException($e->getMessage(), previous: $e);
        }

        // enriched_at IS NULL: only the first write wins.
        $affected = $this->connection->executeStatement(
            'UPDATE product SET ai_description = :description, ai_category = :category, ai_tags = :tags, enriched_at = :now WHERE id = :id AND enriched_at IS NULL',
            [
                'description' => $result->description,
                'category' => $result->category->value,
                'tags' => $result->tags,
                'now' => $this->clock->now()->setTimezone(new DateTimeZone('UTC')),
                'id' => $productId,
            ],
            ['tags' => Types::JSON, 'now' => Types::DATETIME_IMMUTABLE],
        );

        if ($affected === 0) {
            $this->logger->info('enrichment.write_skipped', ['product_id' => $productId]);

            return;
        }

        $this->logger->info('enrichment.done', ['product_id' => $productId]);
    }
}
