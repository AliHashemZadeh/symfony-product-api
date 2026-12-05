<?php

namespace App\Tests\Functional;

use App\Exception\InsufficientStockException;
use App\Service\ProductService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ProductServiceDecrementStockTest extends KernelTestCase
{
    public function testDecrementStockThrowsWhenStockInsufficient(): void
    {
        self::bootKernel();

        /** @var ProductService $productService */
        $productService = self::getContainer()->get(ProductService::class);

        $product = $productService->createProduct([
            'name' => 'Test Product',
            'price' => 100,
            'stock' => 1,
            'description' => 'Test Product Description'
        ]);

        $productService->decrementStock($product->getId(), 1);

        $this->expectException(InsufficientStockException::class);
        $productService->decrementStock($product->getId(), 1);
    }
}
