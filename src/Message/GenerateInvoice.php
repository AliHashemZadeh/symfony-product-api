<?php

namespace App\Message;

final class GenerateInvoice
{
    public function __construct(
        private int    $orderId,
        private string $totalAmount,
        private string $taxAmount,
    )
    {
    }

    public function getOrderId(): int
    {
        return $this->orderId;
    }

    public function getTotalAmount(): string
    {
        return $this->totalAmount;
    }

    public function getTaxAmount(): string
    {
        return $this->taxAmount;
    }
}
