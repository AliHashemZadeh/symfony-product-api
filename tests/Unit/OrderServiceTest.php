<?php

namespace App\Tests\Unit;

use App\Entity\Product;
use App\Exception\InvalidProductPriceException;
use App\Service\OrderService;
use App\Service\ProductService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\MessageBusInterface;

class OrderServiceTest extends TestCase
{
    public function testNullPriceIsRejectedBeforeAnythingHappens(): void
    {
        $productService = $this->createMock(ProductService::class);
        $productService->expects($this->never())->method('decrementStock');

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('wrapInTransaction');

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects($this->never())->method('dispatch');

        $this->expectException(InvalidProductPriceException::class);

        (new OrderService($productService, $entityManager, $bus))->placeOrder(new Product(), 1);
    }
}
