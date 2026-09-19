<?php

namespace App\Service;

use App\Entity\Product;
use App\Exception\InsufficientStockException;
use App\Message\ProductImageUploaded;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Messenger\MessageBusInterface;

class ProductService
{
    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly S3Service $s3Service,
        private readonly MessageBusInterface $bus
    )
    {
    }

    public function getAllProducts(): array
    {
        return $this->productRepository->findAll();
    }

    public function getProductById(int $id): ?Product
    {
        return $this->productRepository->find($id);
    }

    public function createProduct(array $data): Product
    {
        $product = new Product();
        $product->setName($data['name']);
        $product->setPrice($data['price']);
        $product->setStock($data['stock']);
        $product->setDescription($data['description']);

        $this->entityManager->persist($product);

        $this->entityManager->flush();

        return $product;
    }

    public function updateProduct(Product $product, array $data): Product
    {
        if (isset($data['name'])) {
            $product->setName($data['name']);
        }

        if (isset($data['price'])) {
            $product->setPrice($data['price']);
        }

        if (isset($data['stock'])) {
            $product->setStock($data['stock']);
        }

        if (isset($data['description'])) {
            $product->setDescription($data['description']);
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

        $key = sprintf(
            'products/%s/%s',
            $product->getId(),
            uniqid() . '.' . $file->guessExtension()
        );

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
