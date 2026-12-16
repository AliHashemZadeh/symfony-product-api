<?php

namespace App\Tests\Functional;

use App\Entity\Invoice;
use App\Entity\Product;
use App\Message\GenerateInvoice;
use App\Repository\InvoiceRepository;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\MessageBusInterface;

class OrderFlowTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testOrderProducesExactlyOneInvoiceEvenWhenDispatchedTwice(): void
    {
        // 999 cents * 21% = 209.79 cents, which must round up to 210.
        $productId = $this->createProduct(price: 999, stock: 5);

        $this->postOrder(json_encode(['productId' => $productId, 'quantity' => 1]));

        $this->assertResponseStatusCodeSame(201);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame('12.09', $data['totalAmount']);
        $this->assertSame('2.10', $data['taxAmount']);

        $order = static::getContainer()->get(OrderRepository::class)->find($data['id']);
        $this->assertSame('12.09', $order->getTotalAmount());
        $this->assertSame('2.10', $order->getTaxAmount());

        $this->assertSame(1, $this->queued('async'));
        $this->assertCount(0, $this->invoicesFor($data['id']), 'The invoice must be generated asynchronously.');

        static::getContainer()->get(MessageBusInterface::class)
            ->dispatch(new GenerateInvoice($data['id'], '12.09', '2.10'));
        $this->assertSame(2, $this->queued('async'));

        $worker = new CommandTester((new Application(static::$kernel))->find('messenger:consume'));
        $worker->execute(['receivers' => ['async'], '--limit' => 2, '--time-limit' => 10]);
        $worker->assertCommandIsSuccessful();

        // The duplicate insert closed the EntityManager.
        static::getContainer()->get('doctrine')->resetManager();

        $invoices = $this->invoicesFor($data['id']);
        $this->assertCount(1, $invoices);
        $this->assertSame('12.09', $invoices[0]->getTotalAmount());
        $this->assertSame('2.10', $invoices[0]->getTaxAmount());
        $this->assertSame(0, $this->queued('async'));
        $this->assertSame(0, $this->queued('failed'));
    }

    public function testInsufficientStockReturns409AndChangesNothing(): void
    {
        $productId = $this->createProduct(price: 999, stock: 1);

        $this->postOrder(json_encode(['productId' => $productId, 'quantity' => 2]));

        $this->assertResponseStatusCodeSame(409);
        $this->assertStringContainsString('Insufficient stock', $this->errorMessage());
        // wrapInTransaction closed the EntityManager.
        static::getContainer()->get('doctrine')->resetManager();
        $this->assertNothingChanged($productId, 1);
    }

    #[DataProvider('invalidPrices')]
    public function testNonPositivePriceReturns409AndChangesNothing(int $price): void
    {
        $productId = $this->createProduct(price: $price, stock: 5);

        $this->postOrder(json_encode(['productId' => $productId, 'quantity' => 1]));

        $this->assertResponseStatusCodeSame(409);
        $this->assertStringContainsString('has no valid price', $this->errorMessage());
        $this->assertNothingChanged($productId, 5);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidPrices(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-100];
    }

    public function testTotalAboveColumnLimitReturns400AndChangesNothing(): void
    {
        $productId = $this->createProduct(price: 10_000_000, stock: 1000);

        $this->postOrder(json_encode(['productId' => $productId, 'quantity' => 1000]));

        $this->assertResponseStatusCodeSame(400);
        $this->assertStringContainsString('Order total exceeds', $this->errorMessage());
        $this->assertNothingChanged($productId, 1000);
    }

    #[DataProvider('invalidBodies')]
    public function testInvalidBodyIsRejected(string $body, int $status = 422): void
    {
        $this->postOrder($body);

        $this->assertResponseStatusCodeSame($status);
        $this->assertSame(0, $this->queued('async'));
    }

    /**
     * @return iterable<string, array{0: string, 1?: int}>
     */
    public static function invalidBodies(): iterable
    {
        yield 'invalid JSON' => ['{', 400];
        yield 'empty body' => ['', 400];
        yield 'array' => ['[1, 2]'];
        yield 'number' => ['5'];
        yield 'null' => ['null'];
        yield 'missing fields' => ['{}'];
        yield 'missing productId' => ['{"quantity": 1}'];
        yield 'missing quantity' => ['{"productId": 1}'];
        yield 'negative productId' => ['{"productId": -1, "quantity": 1}'];
        yield 'fractional quantity' => ['{"productId": 1, "quantity": 9.99}'];
        yield 'string productId' => ['{"productId": "5", "quantity": 1}'];
        yield 'float productId' => ['{"productId": 5.5, "quantity": 1}'];
        yield 'boolean productId' => ['{"productId": true, "quantity": 1}'];
        yield 'null productId' => ['{"productId": null, "quantity": 1}'];
        yield 'string quantity' => ['{"productId": 1, "quantity": "5"}'];
        yield 'float quantity' => ['{"productId": 1, "quantity": 5.5}'];
        yield 'boolean quantity' => ['{"productId": 1, "quantity": true}'];
        yield 'null quantity' => ['{"productId": 1, "quantity": null}'];
        yield 'zero quantity' => ['{"productId": 1, "quantity": 0}'];
        yield 'negative quantity' => ['{"productId": 1, "quantity": -1}'];
        yield 'quantity above cap' => ['{"productId": 1, "quantity": 1001}'];
    }

    public function testUnknownProductReturns404(): void
    {
        $this->postOrder('{"productId": 999999999, "quantity": 1}');

        $this->assertResponseStatusCodeSame(404);
        $this->assertStringContainsString('Product not found.', $this->errorMessage());
    }

    private function createProduct(int $price, int $stock): int
    {
        $product = (new Product())
            ->setName('Order Fixture')
            ->setPrice($price)
            ->setStock($stock)
            ->setDescription('Order fixture');

        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->persist($product);
        $entityManager->flush();

        return $product->getId();
    }

    private function postOrder(string $body): void
    {
        $this->client->request('POST', '/orders', [], [], ['CONTENT_TYPE' => 'application/json'], $body);
    }

    private function errorMessage(): string
    {
        return json_decode($this->client->getResponse()->getContent(), true)['error'];
    }

    private function queued(string $transport): int
    {
        return static::getContainer()->get('messenger.transport.'.$transport)->getMessageCount();
    }

    /**
     * @return Invoice[]
     */
    private function invoicesFor(int $orderId): array
    {
        return static::getContainer()->get(InvoiceRepository::class)->findBy(['orderId' => $orderId]);
    }

    private function assertNothingChanged(int $productId, int $stock): void
    {
        $this->assertSame($stock, static::getContainer()->get(ProductRepository::class)->find($productId)->getStock());
        $this->assertSame(0, static::getContainer()->get(OrderRepository::class)->count(['product' => $productId]));
        $this->assertSame(0, $this->queued('async'));
    }
}
