<?php

namespace App\Service;

use App\Dto\CreateProductRequest;
use App\Dto\UpdateProductRequest;
use App\Entity\Product;
use App\Exception\InsufficientStockException;
use App\Message\EnrichProduct;
use App\Message\ProductImageUploaded;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Messenger\MessageBusInterface;

class ProductService
{
    private const IMAGE_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly S3Service $s3Service,
        private readonly MessageBusInterface $bus,
        private readonly LoggerInterface $logger
    )
    {
    }

    /**
     * @return Product[]
     */
    public function getAllProducts(): array
    {
        return $this->productRepository->findAll();
    }

    public function getProductById(int $id): ?Product
    {
        return $this->productRepository->find($id);
    }

    public function createProduct(CreateProductRequest $data): Product
    {
        $product = new Product();
        $product->setName($data->name);
        $product->setPrice($data->price);
        $product->setStock($data->stock);
        $product->setDescription($data->description);

        $this->entityManager->persist($product);

        $this->entityManager->flush();

        // The product is saved at this point: a queue failure must not fail the request.
        try {
            $this->bus->dispatch(new EnrichProduct($product->getId()));
        } catch (\Throwable $e) {
            $this->logger->error('enrichment.dispatch_failed', ['product_id' => $product->getId(), 'exception' => $e]);
        }

        return $product;
    }

    public function updateProduct(Product $product, UpdateProductRequest $data): Product
    {
        if ($data->name !== null) {
            $product->setName($data->name);
        }

        if ($data->price !== null) {
            $product->setPrice($data->price);
        }

        if ($data->stock !== null) {
            $product->setStock($data->stock);
        }

        if ($data->description !== null) {
            $product->setDescription($data->description);
        }

        $this->entityManager->flush();

        return $product;
    }

    public function deleteProduct(Product $product): void
    {
        $this->entityManager->remove($product);
        $this->entityManager->flush();
    }

    public function uploadImage(Product $product, UploadedFile $file): Product
    {
        $oldImageKey = $product->getImageKey();

        // Name and extension come from the server: a random name and the sniffed
        // content type, never the client-supplied file name or MIME type.
        $extension = self::IMAGE_EXTENSIONS[$file->getMimeType()]
            ?? throw new \LogicException('Unsupported image type.');

        $key = sprintf('products/%s/%s.%s', $product->getId(), bin2hex(random_bytes(16)), $extension);

        $this->s3Service->upload(
            $file->getPathname(),
            $key
        );

        $product->setImageKey($key);

        $this->entityManager->flush();

        if ($oldImageKey !== null) {
            $this->bus->dispatch(new ProductImageUploaded($oldImageKey));
        }

        return $product;
    }

    public function decrementStock(int $productId, int $quantity): void
    {
        $connection = $this->entityManager->getConnection();

        $affectedRows = $connection->executeStatement(
            'UPDATE product SET stock = stock - :quantity WHERE id = :id AND stock >= :quantity',
            ['quantity' => $quantity, 'id' => $productId]
        );

        if ($affectedRows === 0) {
            throw new InsufficientStockException($productId, $quantity);
        }
    }
}
