<?php

namespace App\Controller;

use App\Exception\InsufficientStockException;
use App\Exception\InvalidProductPriceException;
use App\Exception\OrderTotalTooLargeException;
use App\Service\OrderService;
use App\Service\ProductService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class OrderController extends AbstractController
{
    private const MAX_QUANTITY = 1000;

    public function __construct(
        private readonly OrderService   $orderService,
        private readonly ProductService $productService,
    )
    {
    }

    #[Route('/orders', name: 'store_order', methods: ['POST'])]
    public function store(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent());

        if (!$data instanceof \stdClass) {
            return $this->error('Body must be a JSON object.', Response::HTTP_BAD_REQUEST);
        }

        $productId = $data->productId ?? null;
        $quantity = $data->quantity ?? null;

        if (!is_int($productId) || $productId < 1) {
            return $this->error('productId must be a positive integer.', Response::HTTP_BAD_REQUEST);
        }

        if (!is_int($quantity) || $quantity < 1 || $quantity > self::MAX_QUANTITY) {
            return $this->error(
                sprintf('quantity must be an integer between 1 and %d.', self::MAX_QUANTITY),
                Response::HTTP_BAD_REQUEST
            );
        }

        $product = $this->productService->getProductById($productId);

        if ($product === null) {
            return $this->error('Product not found.', Response::HTTP_NOT_FOUND);
        }

        try {
            $order = $this->orderService->placeOrder($product, $quantity);
        } catch (InvalidProductPriceException|InsufficientStockException $exception) {
            return $this->error($exception->getMessage(), Response::HTTP_CONFLICT);
        } catch (OrderTotalTooLargeException $exception) {
            return $this->error($exception->getMessage(), Response::HTTP_BAD_REQUEST);
        }

        return $this->json([
            'id' => $order->getId(),
            'productId' => $productId,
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
