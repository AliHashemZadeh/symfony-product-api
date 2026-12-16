<?php

namespace App\Service;

use App\Entity\Product;

class ProductResponseFactory
{
    /**
     * @param S3Service $s3Service
     */
    public function __construct(
        private readonly S3Service $s3Service
    )
    {
    }

    /**
     * @param Product $product
     * @return array{id: ?int, name: ?string, price: ?int, stock: ?int, description: ?string, imageUrl: ?string}
     */
    public function create(Product $product): array
    {
        return [
            'id' => $product->getId(),
            'name' => $product->getName(),
            'price' => $product->getPrice(),
            'stock' => $product->getStock(),
            'description' => $product->getDescription(),
            'imageUrl' => $product->getImageKey()
                ? $this->s3Service->getUrl($product->getImageKey())
                : null,
        ];
    }
}
