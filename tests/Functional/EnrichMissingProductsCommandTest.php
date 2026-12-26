<?php

namespace App\Tests\Functional;

use App\Entity\Product;
use App\Message\EnrichProduct;
use App\Tests\Support\FakeEnricher;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;

// app:products:enrich-missing against the real database and Doctrine transport.
class EnrichMissingProductsCommandTest extends KernelTestCase
{
    protected function setUp(): void
    {
        static::bootKernel();

        // Only this test's products are candidates. Rolled back with the test.
        $this->connection()->executeStatement('UPDATE product SET enriched_at = UTC_TIMESTAMP() WHERE enriched_at IS NULL');
    }

    public function testDispatchesOnlyUnenrichedProducts(): void
    {
        [$first, $enriched, $third] = $this->createProducts(3);
        $this->markEnriched($enriched);

        $command = $this->runBackfill();

        $command->assertCommandIsSuccessful();
        $this->assertStringContainsString('Dispatched 2 product(s)', $command->getDisplay());
        $this->assertStringContainsString('daily call cap applies', $command->getDisplay());
        $this->assertDispatched([$first, $third]);
        $this->assertModelNotCalled();
    }

    public function testLimitTakesTheLowestIds(): void
    {
        [$first, $second] = $this->createProducts(3);

        $this->runBackfill(['--limit' => '2'])->assertCommandIsSuccessful();

        $this->assertDispatched([$first, $second]);
        $this->assertModelNotCalled();
    }

    public function testDefaultLimitIsTwenty(): void
    {
        $ids = $this->createProducts(21);

        $this->runBackfill()->assertCommandIsSuccessful();

        $this->assertDispatched(array_slice($ids, 0, 20));
        $this->assertModelNotCalled();
    }

    #[DataProvider('acceptedLimits')]
    public function testAcceptsTheBoundsOfTheLimit(string $limit, int $expected): void
    {
        $ids = $this->createProducts(2);

        $this->runBackfill(['--limit' => $limit])->assertCommandIsSuccessful();

        $this->assertDispatched(array_slice($ids, 0, $expected));
        $this->assertModelNotCalled();
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function acceptedLimits(): iterable
    {
        yield 'lowest' => ['1', 1];
        yield 'highest' => ['500', 2];
    }

    #[DataProvider('invalidLimits')]
    public function testRejectsAnInvalidLimit(string $limit): void
    {
        $this->createProducts(1);

        $command = $this->runBackfill(['--limit' => $limit]);

        $this->assertSame(Command::INVALID, $command->getStatusCode());
        $this->assertStringContainsString('--limit must be a whole number from 1 to 500.', $command->getDisplay());
        $this->assertDispatched([]);
        $this->assertModelNotCalled();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidLimits(): iterable
    {
        yield 'zero' => ['0'];
        yield 'above the maximum' => ['501'];
        yield 'negative' => ['-1'];
        yield 'decimal' => ['1.5'];
        yield 'word' => ['abc'];
        yield 'empty' => [''];
        yield 'leading zeros' => ['007'];
        yield 'leading space' => [' 5'];
        yield 'exponent' => ['1e2'];
        yield 'trailing newline' => ["5\n"];
    }

    public function testRejectsALimitWithoutAValue(): void
    {
        $this->createProducts(1);

        try {
            $this->runBackfill(['--limit' => null]);
            $this->fail('A --limit without a value must be rejected.');
        } catch (InvalidOptionException) {
        }

        $this->assertDispatched([]);
        $this->assertModelNotCalled();
    }

    public function testNoCandidatesIsASuccess(): void
    {
        $command = $this->runBackfill();

        $command->assertCommandIsSuccessful();
        $this->assertStringContainsString('Dispatched 0 product(s)', $command->getDisplay());
        $this->assertDispatched([]);
        $this->assertModelNotCalled();
    }

    #[DataProvider('failingDispatches')]
    public function testFailedDispatchStopsAndReportsHowManyWereQueued(int $failingCall): void
    {
        $ids = $this->createProducts(3);
        $attempted = [];

        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(
            static function (EnrichProduct $message) use (&$attempted, $failingCall): Envelope {
                $attempted[] = $message->getProductId();

                if (count($attempted) === $failingCall) {
                    throw new TransportException('The queue is unavailable.');
                }

                return new Envelope($message);
            },
        );
        static::getContainer()->set(MessageBusInterface::class, $bus);

        $command = $this->runBackfill();

        $this->assertSame(Command::FAILURE, $command->getStatusCode());
        // SymfonyStyle wraps error blocks, so compare with the whitespace collapsed.
        $this->assertStringContainsString(
            sprintf('Dispatched %d of 3 before the failure', $failingCall - 1),
            preg_replace('/\s+/', ' ', $command->getDisplay()),
        );
        // Nothing is attempted after the failure.
        $this->assertSame(array_slice($ids, 0, $failingCall), $attempted);
        $this->assertModelNotCalled();
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function failingDispatches(): iterable
    {
        yield 'the first' => [1];
        yield 'the second' => [2];
    }

    /**
     * Persisted directly: POST /products would queue a message of its own.
     *
     * @return list<int>
     */
    private function createProducts(int $count): array
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $products = [];

        for ($i = 1; $i <= $count; ++$i) {
            $product = (new Product())
                ->setName('Backfill product '.$i)
                ->setPrice(100)
                ->setStock(1)
                ->setDescription('Waiting for enrichment.');
            $entityManager->persist($product);
            $products[] = $product;
        }

        $entityManager->flush();

        return array_map(static fn (Product $product): int => (int) $product->getId(), $products);
    }

    private function markEnriched(int $id): void
    {
        $this->connection()->executeStatement('UPDATE product SET enriched_at = UTC_TIMESTAMP() WHERE id = ?', [$id]);
    }

    /**
     * @param array<string, string|null> $input
     */
    private function runBackfill(array $input = []): CommandTester
    {
        $command = new CommandTester((new Application(static::$kernel))->find('app:products:enrich-missing'));
        $command->execute($input);

        return $command;
    }

    /**
     * @param list<int> $ids
     */
    private function assertDispatched(array $ids): void
    {
        $receiver = static::getContainer()->get('messenger.transport.enrichment');
        $this->assertInstanceOf(ListableReceiverInterface::class, $receiver);

        $messages = array_map(
            static fn (Envelope $envelope): object => $envelope->getMessage(),
            iterator_to_array($receiver->all(), false),
        );

        $this->assertEquals(array_map(static fn (int $id): EnrichProduct => new EnrichProduct($id), $ids), $messages);
    }

    private function assertModelNotCalled(): void
    {
        $this->assertSame(0, static::getContainer()->get(FakeEnricher::class)->calls());
        $this->assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM llm_usage_daily'));
    }

    private function connection(): Connection
    {
        return static::getContainer()->get('doctrine.dbal.default_connection');
    }
}
