<?php

namespace App\Controller;

use App\Entity\Product;
use App\Service\MessageGenerator;
use App\Service\ProductService;
use App\Service\S3Service;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ProductController extends AbstractController
{
    public function __construct(
        private readonly ProductService $productService,
        private readonly S3Service      $s3Service,
//        private readonly MessageGenerator $messageGenerator,
    )
    {
    }

    #[Route('/products', name: 'products', methods: ['GET'])]
    public function index(): JsonResponse
    {
        $products = $this->productService->getAllProducts();

        return $this->json($products);
    }

    #[Route('/products', name: 'store_product', methods: ['POST'])]
    public function store(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $product = $this->productService->createProduct($data);

        return $this->json([
            'message' => 'Saved new product',
            'id' => $product->getId()
        ], Response::HTTP_CREATED);
    }

    #[Route('/products/{id}', name: 'product_show', methods: ['GET'])]
    public function show(Product $product): JsonResponse
    {
        return $this->json([
            'id' => $product->getId(),
            'name' => $product->getName(),
            'price' => $product->getPrice(),
            'description' => $product->getDescription(),
            'imageUrl' => $product->getImageKey()
                ? $this->s3Service->getUrl($product->getImageKey())
                : null,
        ]);
    }

    #[Route('/products/{id}', name: 'update_product', methods: ['PUT'])]
    public function update(Product $product, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $updatedProduct = $this->productService->updateProduct($product, $data);

        return $this->json($updatedProduct);
    }

    #[Route('/products/{id}', name: 'delete_product', methods: ['DELETE'])]
    public function delete(Product $product): JsonResponse
    {
        $this->productService->deleteProduct($product);

        return $this->json([
            'message' => 'Product has been deleted.'
        ]);
    }

    #[Route('/products/{id}/image', methods: ['POST'])]
    public function uploadImage(Product $product, Request $request): JsonResponse
    {
        $file = $request->files->get('image');

        $this->productService->uploadImage($product, $file);

        return $this->json([
            'message' => 'Image uploaded.'
        ]);
    }

    //    #[Route('/product/new')]
//    public function new(): Response
//    {
//        return new Response($this->messageGenerator->getHappyMessage());
//    }
}
