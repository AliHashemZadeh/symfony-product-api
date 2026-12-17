<?php

namespace App\Controller;

use App\Dto\CreateProductRequest;
use App\Dto\UpdateProductRequest;
use App\Entity\Product;
use App\Service\ProductResponseFactory;
use App\Service\ProductService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;

class ProductController extends AbstractController
{
    public function __construct(
        private readonly ProductService         $productService,
        private readonly ProductResponseFactory $productResponseFactory
    )
    {
    }

    #[Route('/products', name: 'products', methods: ['GET'])]
    public function index(): JsonResponse
    {
        return $this->json(
            array_map(
                fn(Product $product) => $this->productResponseFactory->create($product),
                $this->productService->getAllProducts()
            )
        );
    }

    #[Route('/products', name: 'store_product', methods: ['POST'], format: 'json')]
    public function store(#[MapRequestPayload(acceptFormat: 'json')] CreateProductRequest $data): JsonResponse
    {
        $product = $this->productService->createProduct($data);

        return $this->json(
            $this->productResponseFactory->create($product),
            Response::HTTP_CREATED);
    }

    #[Route('/products/{id}', name: 'product_show', methods: ['GET'])]
    public function show(Product $product): JsonResponse
    {
        return $this->json($this->productResponseFactory->create($product));
    }

    #[Route('/products/{id}', name: 'update_product', methods: ['PUT'], format: 'json')]
    public function update(
        Product $product,
        #[MapRequestPayload(acceptFormat: 'json')] UpdateProductRequest $data
    ): JsonResponse
    {
        $updatedProduct = $this->productService->updateProduct($product, $data);

        return $this->json($this->productResponseFactory->create($updatedProduct));
    }

    #[Route('/products/{id}', name: 'delete_product', methods: ['DELETE'])]
    public function delete(Product $product): JsonResponse
    {
        $this->productService->deleteProduct($product);

        return $this->json([
            'message' => 'Product has been deleted.'
        ]);
    }

    #[Route('/products/{id}/image', name: 'upload_product_image', methods: ['POST'], format: 'json')]
    public function uploadImage(
        Product $product,
        #[MapUploadedFile(
            new Assert\Image(maxSize: '2M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp']),
            name: 'image',
        )] UploadedFile $image,
    ): JsonResponse
    {
        $this->productService->uploadImage($product, $image);

        return $this->json([
            'message' => 'Image uploaded.'
        ]);
    }
}
