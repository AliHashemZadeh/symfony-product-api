<?php

namespace App\Controller;

use App\Dto\CreateOrderRequest;
use App\Exception\InsufficientStockException;
use App\Exception\InvalidProductPriceException;
use App\Exception\OrderTotalTooLargeException;
use App\Service\OrderService;
use App\Service\ProductService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

class OrderController extends AbstractController
{
    public function __construct(
        private readonly OrderService   $orderService,
        private readonly ProductService $productService,
    )
    {
    }

    #[Route('/orders', name: 'store_order', methods: ['POST'], format: 'json')]
    public function store(#[MapRequestPayload(acceptFormat: 'json')] CreateOrderRequest $data): JsonResponse
    {
        $product = $this->productService->getProductById($data->productId);

        if ($product === null) {
            return $this->error('Product not found.', Response::HTTP_NOT_FOUND);
        }

        try {
            $order = $this->orderService->placeOrder($product, $data->quantity);
        } catch (InvalidProductPriceException|InsufficientStockException $exception) {
            return $this->error($exception->getMessage(), Response::HTTP_CONFLICT);
        } catch (OrderTotalTooLargeException $exception) {
            return $this->error($exception->getMessage(), Response::HTTP_BAD_REQUEST);
        }

        return $this->json([
            'id' => $order->getId(),
            'productId' => $data->productId,
            'quantity' => $order->getQuantity(),
            'totalAmount' => $order->getTotalAmount(),
            'taxAmount' => $order->getTaxAmount(),
        ], Response::HTTP_CREATED);
    }

    private function error(string $message, int $status): JsonResponse
    {
        return $this->json(['error' => $message], $status);
    }
}
