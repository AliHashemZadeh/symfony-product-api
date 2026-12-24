<?php

namespace App\Tests\Functional;

use App\Exception\EnrichmentPermanentException;
use App\Exception\EnrichmentTransientException;
use App\Message\EnrichProduct;
use App\Tests\Support\FakeEnricher;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;

// POST /products through the real Doctrine transport and worker, with FakeEnricher.
class EnrichProductFlowTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testCreatedProductIsEnrichedOnceByTheWorker(): void
    {
        $id = $this->postProduct();

        $this->assertEquals([new EnrichProduct($id)], $this->messages('enrichment'));
        $this->assertSame(0, $this->rows('async'));
        $this->assertSame(0, $this->enricher()->calls(), 'The request must not call the model.');

        $this->consumeOne();

        $row = $this->aiColumns($id);
        $this->assertSame(FakeEnricher::defaultResult()->description, $row['ai_description']);
        $this->assertSame('other', $row['ai_category']);
        $this->assertSame(['fake', 'test'], json_decode($row['ai_tags'], true));
        $this->assertNotNull($row['enriched_at']);
        $this->assertSame(1, $this->enricher()->calls());
        $this->assertSame(0, $this->rows('enrichment'));
        $this->assertSame(0, $this->rows('failed'));

        static::getContainer()->get(MessageBusInterface::class)->dispatch(new EnrichProduct($id));
        $this->assertSame(1, $this->rows('enrichment'));

        $this->consumeOne();

        $this->assertSame(1, $this->enricher()->calls());
        $this->assertSame($row, $this->aiColumns($id));
        $this->assertSame(0, $this->rows('enrichment'));
        $this->assertSame(0, $this->rows('failed'));
    }

    public function testFailedDispatchLogsAnErrorAndStillReturns201(): void
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willThrowException(new TransportException('The queue is unavailable.'));
        static::getContainer()->set(MessageBusInterface::class, $bus);

        $logs = new TestHandler();
        static::getContainer()->get('monolog.logger')->pushHandler($logs);

        $id = $this->postProduct();

        $this->assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM product WHERE id = ?', [$id]));
        $this->assertSame(0, $this->rows('enrichment'));

        $errors = array_values(array_filter(
            $logs->getRecords(),
            static fn (LogRecord $record): bool => $record->level === Level::Error,
        ));
        $this->assertCount(1, $errors);
        $this->assertSame('enrichment.dispatch_failed', $errors[0]->message);
        $this->assertSame($id, $errors[0]->context['product_id']);
    }

    public function testCreationDoesNotDependOnTheEnricher(): void
    {
        $this->enricher()->willThrow(new EnrichmentPermanentException('rejected'));

        $this->postProduct();

        $this->assertSame(0, $this->enricher()->calls());
        $this->assertSame(1, $this->rows('enrichment'));
    }

    public function testPermanentFailureGoesToFailedWithoutARetry(): void
    {
        $id = $this->postProduct();
        $this->enricher()->willThrow(new EnrichmentPermanentException('rejected'));

        $this->consumeOne();

        $this->assertSame(1, $this->enricher()->calls());
        $this->assertSame(0, $this->rows('enrichment'));
        $this->assertSame(1, $this->rows('failed'));
        $this->assertSame(0, RedeliveryStamp::getRetryCountFromEnvelope($this->envelopes('failed')[0]));
        $this->assertNull($this->aiColumns($id)['enriched_at']);
    }

    public function testTransientFailureIsRequeuedAndTheCapStaysCounted(): void
    {
        $this->postProduct();
        $connection = $this->connection();
        $seen = [];
        $this->enricher()
            ->onEnrich(function () use ($connection, &$seen): void {
                // Level 0 = the cap increment is already committed when the model is called.
                // A doctrine_transaction middleware would make it 1 (and roll the count back).
                $seen[] = [$connection->getTransactionNestingLevel(), $this->capUsed()];
            })
            ->willThrow(new EnrichmentTransientException('busy'));

        $this->consumeOne();

        $this->assertSame([[0, 1]], $seen);
        $this->assertSame(1, $this->capUsed());
        $this->assertSame(1, $this->rows('enrichment'));
        $this->assertSame(0, $this->rows('failed'));
    }

    public function testEnrichmentRetriesThreeTimesWithBackoff(): void
    {
        $strategy = static::getContainer()->get('messenger.retry.multiplier_retry_strategy.enrichment');

        foreach ([10_000, 30_000, 90_000] as $retries => $delay) {
            $envelope = new Envelope(new EnrichProduct(1), [new RedeliveryStamp($retries)]);

            $this->assertTrue($strategy->isRetryable($envelope));
            // Symfony adds up to 10% jitter.
            $this->assertEqualsWithDelta($delay, $strategy->getWaitingTime($envelope), $delay * 0.1);
        }

        $this->assertFalse($strategy->isRetryable(new Envelope(new EnrichProduct(1), [new RedeliveryStamp(3)])));
    }

    private function postProduct(): int
    {
        $this->client->request('POST', '/products', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'name' => 'Espresso Grinder',
            'price' => 12900,
            'stock' => 3,
            'description' => 'Conical burr grinder.',
        ], JSON_THROW_ON_ERROR));

        $this->assertResponseStatusCodeSame(201);

        return json_decode($this->client->getResponse()->getContent(), true)['id'];
    }

    // --time-limit: a missing message fails the assertions instead of hanging the run.
    private function consumeOne(): void
    {
        $worker = new CommandTester((new Application(static::$kernel))->find('messenger:consume'));
        $worker->execute(['receivers' => ['enrichment'], '--limit' => 1, '--time-limit' => 10]);
        $worker->assertCommandIsSuccessful();
    }

    private function enricher(): FakeEnricher
    {
        return static::getContainer()->get(FakeEnricher::class);
    }

    private function connection(): Connection
    {
        return static::getContainer()->get('doctrine.dbal.default_connection');
    }

    /**
     * @return list<object>
     */
    private function messages(string $transport): array
    {
        return array_map(static fn (Envelope $envelope): object => $envelope->getMessage(), $this->envelopes($transport));
    }

    /**
     * @return list<Envelope>
     */
    private function envelopes(string $transport): array
    {
        $receiver = static::getContainer()->get('messenger.transport.'.$transport);
        $this->assertInstanceOf(ListableReceiverInterface::class, $receiver);

        return iterator_to_array($receiver->all(), false);
    }

    /**
     * Counts delayed (retry) rows too, which the transport's getMessageCount() leaves out.
     */
    private function rows(string $queue): int
    {
        // The "async" DSN sets no queue_name, so its rows are in "default".
        $queue = $queue === 'async' ? 'default' : $queue;

        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE queue_name = ?', [$queue]);
    }

    private function capUsed(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COALESCE(SUM(calls), 0) FROM llm_usage_daily');
    }

    /**
     * @return array<string, mixed>
     */
    private function aiColumns(int $id): array
    {
        return $this->connection()->fetchAssociative(
            'SELECT ai_description, ai_category, ai_tags, enriched_at FROM product WHERE id = ?',
            [$id],
        );
    }
}
