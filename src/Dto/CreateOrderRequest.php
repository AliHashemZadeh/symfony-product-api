<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

// Properties rather than constructor arguments: on a type error the serializer
// still calls a constructor with the raw value, which truncates 9.99 to int.
final class CreateOrderRequest
{
    private const MAX_QUANTITY = 1000;

    #[Assert\Positive]
    #[Assert\NotNull]
    public int $productId;

    #[Assert\Range(min: 1, max: self::MAX_QUANTITY)]
    #[Assert\NotNull]
    public int $quantity;
}
