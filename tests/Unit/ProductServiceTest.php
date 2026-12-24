<?php

namespace App\Tests\Unit;

use App\Dto\CreateProductRequest;
use App\Entity\Product;
use App\Message\EnrichProduct;
use App\Repository\ProductRepository;
use App\Service\ProductService;
use App\Service\S3Service;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

class ProductServiceTest extends TestCase
{
    private EntityManagerInterface&MockObject $entityManager;
    private MessageBusInterface&Stub $bus;
    private LoggerInterface&MockObject $logger;
    private ProductService $productService;

    protected function setUp(): void
    {
        $productRepository = $this->createStub(ProductRepository::class);

        $this->entityManager = $this->createMock(EntityManagerInterface::class);

        $s3Service = $this->createStub(S3Service::class);

        $this->bus = $this->createStub(MessageBusInterface::class);

        $this->logger = $this->createMock(LoggerInterface::class);

        $this->productService = new ProductService(
            $productRepository,
            $this->entityManager,
            $s3Service,
            $this->bus,
            $this->logger
        );
    }

    public function testCreateProduct(): void
    {
        $data = new CreateProductRequest();
        $data->name = 'MacBook';
        $data->price = 2500000;
        $data->stock = 2;
        $data->description = 'test description';

        $calls = [];

        // The mocked EntityManager assigns no id, so persist does it here.
        $this->entityManager
            ->expects(self::once())
            ->method('persist')
            ->willReturnCallback(static function (Product $product): void {
                (new \ReflectionProperty(Product::class, 'id'))->setValue($product, 42);
            });

        $this->entityManager
            ->expects(self::once())
            ->method('flush')
            ->willReturnCallback(static function () use (&$calls): void {
                $calls[] = 'flush';
            });

        $this->bus
            ->method('dispatch')
            ->willReturnCallback(static function (object $message) use (&$calls): Envelope {
                $calls[] = $message;

                return new Envelope($message);
            });

        $this->logger
            ->expects(self::never())
            ->method('error');

        $product = $this->productService->createProduct($data);

        $this->assertInstanceOf(Product::class, $product);
        $this->assertSame('MacBook', $product->getName());
        $this->assertSame(2500000, $product->getPrice());
        $this->assertSame(2, $product->getStock());
        $this->assertSame('test description', $product->getDescription());
        $this->assertEquals(['flush', new EnrichProduct(42)], $calls);
    }
}
