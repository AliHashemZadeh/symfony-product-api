<?php

namespace App\Tests\Functional;

use App\Entity\Product;
use App\Exception\InsufficientStockException;
use App\Service\ProductService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ProductServiceDecrementStockTest extends KernelTestCase
{
    private ?Product $product = null;

    public function testDecrementStockThrowsWhenStockInsufficient(): void
    {
        self::bootKernel();

        /** @var ProductService $productService */
        $productService = self::getContainer()->get(ProductService::class);

        $this->product = $productService->createProduct([
            'name' => 'Test Product',
            'price' => 100,
            'stock' => 1,
            'description' => 'Test Product Description'
        ]);

        $productService->decrementStock($this->product->getId(), 1);

        $this->expectException(InsufficientStockException::class);
        $productService->decrementStock($this->product->getId(), 1);
    }

    protected function tearDown(): void
    {
        if ($this->product !== null) {
            self::getContainer()->get(ProductService::class)->deleteProduct($this->product);
        }
        parent::tearDown();
    }
}
