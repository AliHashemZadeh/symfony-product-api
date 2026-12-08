<?php

namespace App\Tests\Functional;

use App\Dto\CreateProductRequest;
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

        $data = new CreateProductRequest();
        $data->name = 'Test Product';
        $data->price = 100;
        $data->stock = 1;
        $data->description = 'Test Product Description';

        $product = $productService->createProduct($data);

        $productService->decrementStock($product->getId(), 1);

        $this->expectException(InsufficientStockException::class);
        $productService->decrementStock($product->getId(), 1);
    }
}
