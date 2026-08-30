<?php

namespace App\Message;

final class ProductImageUploaded
{
    public function __construct(
        private string $oldImageKey
    )
    {
    }

    public function getOldImageKey(): string
    {
        return $this->oldImageKey;
    }
}
