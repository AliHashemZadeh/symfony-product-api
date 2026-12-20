<?php

namespace App\Tests\Unit;

use App\Entity\Product;
use App\Service\ProductResponseFactory;
use App\Service\S3Service;
use PHPUnit\Framework\TestCase;

class ProductResponseFactoryTest extends TestCase
{
    public function testCreateReturnsImageUrlWhenImageKeyExists(): void
    {
        $product = new Product();
        $product->setName('MacBook');
        $product->setPrice(2500000);
        $product->setStock(2);
        $product->setDescription('test description');
        $product->setImageKey('products/1/test.jpg');

        $s3Service = $this->createMock(S3Service::class);
        $s3Service->expects(self::once())
            ->method('getUrl')
            ->with('products/1/test.jpg')
            ->willReturn('https://bucket.s3.region.amazonaws.com/products/1/test.jpg?signed');

        $factory = new ProductResponseFactory($s3Service);

        $result = $factory->create($product);

        self::assertSame('https://bucket.s3.region.amazonaws.com/products/1/test.jpg?signed', $result['imageUrl']);
    }

    public function testCreateReturnsNullImageUrlWhenNoImageKey(): void
    {
        $product = new Product();
        $product->setName('MacBook');
        $product->setPrice(2500000);
        $product->setDescription('test description');

        $s3Service = $this->createMock(S3Service::class);
        $s3Service->expects(self::never())->method('getUrl');

        $factory = new ProductResponseFactory($s3Service);

        $result = $factory->create($product);

        self::assertNull($result['imageUrl']);
    }

    public function testCreateReturnsNullAiBlockWhenNotEnriched(): void
    {
        $product = (new Product())
            ->setName('MacBook')
            ->setPrice(100)
            ->setDescription('test description');

        $result = (new ProductResponseFactory($this->createStub(S3Service::class)))->create($product);

        self::assertArrayHasKey('ai', $result);
        self::assertNull($result['ai']);
    }
}
