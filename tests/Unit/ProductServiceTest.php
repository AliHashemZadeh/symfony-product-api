<?php

namespace App\Tests\Unit;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\ProductService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class ProductServiceTest extends TestCase
{
    private ProductRepository $productRepository;
    private EntityManagerInterface $entityManager;
    private ProductService $productService;

    protected function setUp(): void
    {
        $this->productRepository = $this->createStub(ProductRepository::class);

        $this->entityManager = $this->createMock(EntityManagerInterface::class);

        $this->productService = new ProductService(
            $this->productRepository,
            $this->entityManager
        );
    }

    public function testCreateProduct(): void
    {
        $data = [
            'name' => 'MacBook',
            'price' => 2500000,
            'description' => 'test description'
        ];

        $this->entityManager
            ->expects(self::once())
            ->method('persist');

        $this->entityManager
            ->expects(self::once())
            ->method('flush');

        $product = $this->productService->createProduct($data);

        $this->assertInstanceOf(Product::class, $product);

        $this->assertEquals('MacBook', $product->getName());

        $this->assertEquals(2500000, $product->getPrice());
    }
}
