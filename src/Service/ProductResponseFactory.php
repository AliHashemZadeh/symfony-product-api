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
     * @return array{id: ?int, name: ?string, price: ?int, stock: ?int, description: ?string, imageUrl: ?string, ai: array{description: ?string, category: ?string, tags: list<string>, enrichedAt: string}|null}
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
            'ai' => $this->createAiBlock($product),
        ];
    }

    /**
     * @return array{description: ?string, category: ?string, tags: list<string>, enrichedAt: string}|null
     */
    private function createAiBlock(Product $product): ?array
    {
        $enrichedAt = $product->getEnrichedAt();
        if ($enrichedAt === null) {
            return null;
        }

        return [
            'description' => $product->getAiDescription(),
            'category' => $product->getAiCategory(),
            'tags' => $product->getAiTags() ?? [],
            'enrichedAt' => $enrichedAt->format(DATE_ATOM),
        ];
    }
}
