<?php

namespace App\Tests\Unit;

use App\Dto\CreateProductRequest;
use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\ProductService;
use App\Service\S3Service;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\MessageBusInterface;

class ProductServiceTest extends TestCase
{
    private EntityManagerInterface&MockObject $entityManager;
    private ProductService $productService;

    protected function setUp(): void
    {
        $productRepository = $this->createStub(ProductRepository::class);

        $this->entityManager = $this->createMock(EntityManagerInterface::class);

        $s3Service = $this->createStub(S3Service::class);

        $bus = $this->createStub(MessageBusInterface::class);

        $this->productService = new ProductService(
            $productRepository,
            $this->entityManager,
            $s3Service,
            $bus
        );
    }

    public function testCreateProduct(): void
    {
        $data = new CreateProductRequest();
        $data->name = 'MacBook';
        $data->price = 2500000;
        $data->stock = 2;
        $data->description = 'test description';

        $this->entityManager
            ->expects(self::once())
            ->method('persist');

        $this->entityManager
            ->expects(self::once())
            ->method('flush');

        $product = $this->productService->createProduct($data);

        $this->assertInstanceOf(Product::class, $product);
        $this->assertSame('MacBook', $product->getName());
        $this->assertSame(2500000, $product->getPrice());
        $this->assertSame(2, $product->getStock());
        $this->assertSame('test description', $product->getDescription());
    }
}
