<?php

namespace App\Service;

use App\Entity\Product;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class ProductService
{
    /**
     * @param ProductRepository $productRepository
     * @param EntityManagerInterface $entityManager
     * @param S3Service $s3Service
     */
    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly S3Service $s3Service,
    )
    {
    }

    /**
     * @return array
     */
    public function getAllProducts(): array
    {
        return $this->productRepository->findAll();
    }

    /**
     * @param int $id
     * @return Product|null
     */
    public function getProductById(int $id): ?Product
    {
        return $this->productRepository->find($id);
    }

    /**
     * @param array $data
     * @return Product
     */
    public function createProduct(array $data): Product
    {
        $product = new Product();
        $product->setName($data['name']);
        $product->setPrice($data['price']);
        $product->setDescription($data['description']);

        // tell Doctrine you want to (eventually) save the Product (no queries yet)
        $this->entityManager->persist($product);

        // actually executes the queries (i.e. the INSERT query)
        $this->entityManager->flush();

        return $product;
    }

    /**
     * @param Product $product
     * @param array $data
     * @return Product
     */
    public function updateProduct(Product $product, array $data): Product
    {
        if (isset($data['name'])) {
            $product->setName($data['name']);
        }

        if (isset($data['price'])) {
            $product->setPrice($data['price']);
        }

        if (isset($data['description'])) {
            $product->setDescription($data['description']);
        }

        $this->entityManager->flush();

        return $product;
    }

    /**
     * @param Product $product
     * @return void
     */
    public function deleteProduct(Product $product): void
    {
        $this->entityManager->remove($product);
        $this->entityManager->flush();
    }

    /**
     * @param Product $product
     * @param UploadedFile $file
     * @return Product
     */
    public function uploadImage(Product $product, UploadedFile $file): Product
    {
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

        return $product;
    }
}
