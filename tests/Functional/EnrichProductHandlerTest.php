<?php

namespace App\Tests\Functional;

use App\Entity\Product;
use App\Enrichment\EnrichmentInput;
use App\Exception\EnrichmentPermanentException;
use App\Exception\EnrichmentTransientException;
use App\Exception\InvalidEnrichmentOutputException;
use App\Message\EnrichProduct;
use App\MessageHandler\EnrichProductHandler;
use App\Service\DailyCallCap;
use App\Tests\Support\FakeEnricher;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

// One test per handler outcome. The handler is built by hand on the real database, so
// each test picks its own cap, clock and logger.
class EnrichProductHandlerTest extends KernelTestCase
{
    private const DAY = '2030-03-01';
    private const NOW = self::DAY.' 12:00:00';

    private const UNENRICHED = ['ai_description' => null, 'ai_category' => null, 'ai_tags' => null, 'enriched_at' => null];

    private const WINNER = [
        'ai_description' => 'Written by the worker that got there first.',
        'ai_category' => 'home_kitchen',
        'ai_tags' => '["winner"]',
        'enriched_at' => '2030-02-28 08:00:00',
    ];

    private Connection $connection;
    private FakeEnricher $enricher;
    private TestHandler $logs;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection = static::getContainer()->get('doctrine.dbal.default_connection');
        $this->enricher = new FakeEnricher();
        $this->logs = new TestHandler();
    }

    public function testSuccessWritesTheAiColumnsAndLogsOnlyTheProductId(): void
    {
        $id = $this->persistProduct();
        $inputs = [];
        $this->enricher->onEnrich(static function (EnrichmentInput $input) use (&$inputs): void {
            $inputs[] = $input;
        });

        $this->handle($id);

        $this->assertEquals([new EnrichmentInput($id, 'Fixture Product', 'Fixture description')], $inputs);
        $row = $this->aiColumns($id);
        $this->assertSame(FakeEnricher::defaultResult()->description, $row['ai_description']);
        $this->assertSame('other', $row['ai_category']);
        $this->assertSame(['fake', 'test'], json_decode($row['ai_tags'], true));
        $this->assertSame(self::NOW, $row['enriched_at']);
        $this->assertSame(1, $this->capUsed());
        $this->assertSame([['Info', 'enrichment.done', ['product_id' => $id]]], $this->logged());
    }

    public function testTransientFailureIsRethrownAsIs(): void
    {
        $id = $this->persistProduct();
        $failure = new EnrichmentTransientException('HTTP 529');
        $this->enricher->willThrow($failure);

        $this->assertSame($failure, $this->thrownBy($id));
        $this->assertSame(self::UNENRICHED, $this->aiColumns($id));
        $this->assertSame(1, $this->capUsed());
        $this->assertSame([], $this->logged());
    }

    #[DataProvider('permanentFailures')]
    public function testPermanentFailureIsUnrecoverable(EnrichmentPermanentException $failure): void
    {
        $id = $this->persistProduct();
        $this->enricher->willThrow($failure);

        $thrown = $this->thrownBy($id);

        $this->assertInstanceOf(UnrecoverableMessageHandlingException::class, $thrown);
        $this->assertSame($failure, $thrown->getPrevious());
        $this->assertSame($failure->getMessage(), $thrown->getMessage());
        $this->assertSame(self::UNENRICHED, $this->aiColumns($id));
        $this->assertSame(1, $this->capUsed());
    }

    /**
     * @return iterable<string, array{EnrichmentPermanentException}>
     */
    public static function permanentFailures(): iterable
    {
        yield 'bad or revoked key (401, 403)' => [new EnrichmentPermanentException('HTTP 401')];
        yield 'bad request, unknown model, too large, spend limit (400, 404, 413)' => [new EnrichmentPermanentException('HTTP 400')];
        yield 'not configured' => [new EnrichmentPermanentException('Anthropic enrichment is not configured.')];
        yield 'invalid output' => [new InvalidEnrichmentOutputException('The model did not return valid JSON.')];
    }

    public function testUnknownExceptionIsRethrownAsIs(): void
    {
        $id = $this->persistProduct();
        $failure = new \LogicException('unexpected');
        $this->enricher->willThrow($failure);

        $this->assertSame($failure, $this->thrownBy($id));
        $this->assertSame(self::UNENRICHED, $this->aiColumns($id));
    }

    public function testMissingProductIsAcknowledgedWithoutACall(): void
    {
        $this->handle(999999999);

        $this->assertSame(0, $this->enricher->calls());
        $this->assertNull($this->capUsed());
        $this->assertSame([['Info', 'enrichment.product_missing', ['product_id' => 999999999]]], $this->logged());
    }

    public function testEnrichedProductIsSkippedWithoutACallOrCapUse(): void
    {
        // The EntityManager still holds this product with enriched_at = null: a handler
        // reading through the repository would pay for a second call.
        $id = $this->persistProduct();
        $this->writeWinner($id);

        $this->handle($id);

        $this->assertSame(0, $this->enricher->calls());
        $this->assertNull($this->capUsed());
        $this->assertSame(self::WINNER, $this->aiColumns($id));
        $this->assertSame([['Info', 'enrichment.already_enriched', ['product_id' => $id]]], $this->logged());
    }

    #[DataProvider('reachedCaps')]
    public function testReachedCapSkipsTheCall(int $cap, int $alreadyUsed): void
    {
        $id = $this->persistProduct();
        $this->connection->insert('llm_usage_daily', ['day' => self::DAY, 'calls' => $alreadyUsed]);

        $this->handle($id, $cap);

        $this->assertSame(0, $this->enricher->calls());
        $this->assertSame($alreadyUsed, $this->capUsed());
        $this->assertSame(self::UNENRICHED, $this->aiColumns($id));
        $this->assertSame([['Warning', 'enrichment.cap_reached', ['product_id' => $id]]], $this->logged());
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function reachedCaps(): iterable
    {
        yield 'kill switch' => [0, 0];
        yield 'used up' => [1, 1];
    }

    public function testLosingTheWriteRaceKeepsTheWinnersValues(): void
    {
        $id = $this->persistProduct();
        // Another worker writes while this one is waiting for the model.
        $this->enricher->onEnrich(fn () => $this->writeWinner($id));

        $this->handle($id);

        $this->assertSame(1, $this->enricher->calls());
        $this->assertSame(self::WINNER, $this->aiColumns($id));
        $this->assertSame([['Info', 'enrichment.write_skipped', ['product_id' => $id]]], $this->logged());
    }

    private function handle(int $productId, int $cap = 10): void
    {
        $clock = new MockClock(self::NOW.' UTC');
        $handler = new EnrichProductHandler(
            $this->connection,
            new DailyCallCap($this->connection, $clock, $cap),
            $this->enricher,
            $clock,
            new Logger('test', [$this->logs]),
        );

        $handler(new EnrichProduct($productId));
    }

    private function thrownBy(int $productId): \Throwable
    {
        try {
            $this->handle($productId);
        } catch (\Throwable $e) {
            return $e;
        }

        $this->fail('The handler was expected to throw.');
    }

    private function persistProduct(): int
    {
        $product = (new Product())
            ->setName('Fixture Product')
            ->setPrice(100)
            ->setStock(1)
            ->setDescription('Fixture description');

        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->persist($product);
        $entityManager->flush();

        return $product->getId();
    }

    private function writeWinner(int $id): void
    {
        $this->connection->update('product', self::WINNER, ['id' => $id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function aiColumns(int $id): array
    {
        return $this->connection->fetchAssociative(
            'SELECT ai_description, ai_category, ai_tags, enriched_at FROM product WHERE id = ?',
            [$id],
        );
    }

    private function capUsed(): ?int
    {
        $calls = $this->connection->fetchOne('SELECT calls FROM llm_usage_daily WHERE day = ?', [self::DAY]);

        return $calls === false ? null : (int) $calls;
    }

    /**
     * @return list<array{string, string, array<mixed>}>
     */
    private function logged(): array
    {
        return array_map(
            static fn (LogRecord $record): array => [$record->level->name, $record->message, $record->context],
            array_values($this->logs->getRecords()),
        );
    }
}
