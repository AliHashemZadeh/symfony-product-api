<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

// Partial update: an omitted or null field is left unchanged.
// Properties rather than constructor arguments: on a type error the serializer
// still calls a constructor with the raw value, which truncates 9.99 to int.
final class UpdateProductRequest
{
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $name = null;

    #[Assert\Positive]
    #[Assert\LessThanOrEqual(2147483647)]
    public ?int $price = null;

    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(2147483647)]
    public ?int $stock = null;

    #[Assert\Length(max: 65535, countUnit: Assert\Length::COUNT_BYTES)]
    public ?string $description = null;
}
