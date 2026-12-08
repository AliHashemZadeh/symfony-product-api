<?php

namespace App\Service;

use App\Entity\Order;
use App\Entity\Product;
use App\Exception\InvalidProductPriceException;
use App\Exception\OrderTotalTooLargeException;
use App\Message\GenerateInvoice;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

class OrderService
{
    private const VAT_PERCENT = 21;

    // Largest value a DECIMAL(10,2) column holds, in cents.
    private const MAX_TOTAL_CENTS = 9_999_999_999;

    public function __construct(
        private readonly ProductService         $productService,
        private readonly EntityManagerInterface $entityManager,
        private readonly MessageBusInterface    $bus,
    )
    {
    }

    public function placeOrder(Product $product, int $quantity): Order
    {
        $price = $product->getPrice();

        if ($price === null || $price <= 0) {
            throw new InvalidProductPriceException($product->getId());
        }

        $net = $price * $quantity;
        $tax = intdiv($net * self::VAT_PERCENT + 50, 100);
        $total = $net + $tax;

        if ($total > self::MAX_TOTAL_CENTS) {
            throw new OrderTotalTooLargeException();
        }

        // The Doctrine transport shares this connection, so the stock update,
        // the order and the queued message commit or roll back together.
        return $this->entityManager->wrapInTransaction(function () use ($product, $quantity, $total, $tax): Order {
            $this->productService->decrementStock($product->getId(), $quantity);

            $order = new Order($product, $quantity, $this->formatCents($total), $this->formatCents($tax));
            $this->entityManager->persist($order);
            $this->entityManager->flush();

            $this->bus->dispatch(new GenerateInvoice($order->getId(), $order->getTotalAmount(), $order->getTaxAmount()));

            return $order;
        });
    }

    private function formatCents(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
