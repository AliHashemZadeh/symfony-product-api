<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

// Properties rather than constructor arguments: on a type error the serializer
// still calls a constructor with the raw value, which truncates 9.99 to int.
final class CreateProductRequest
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public string $name;

    // Integer cents. The upper bound is the largest value of an INT column.
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(2147483647)]
    #[Assert\NotNull]
    public int $price;

    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(2147483647)]
    #[Assert\NotNull]
    public int $stock;

    #[Assert\Length(max: 65535, countUnit: Assert\Length::COUNT_BYTES)]
    #[Assert\NotNull]
    public string $description;
}
