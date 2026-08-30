<?php

namespace App\MessageHandler;

use App\Message\ProductImageUploaded;
use App\Service\S3Service;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
class ProductImageUploadedHandler
{
    public function __construct(
        private readonly S3Service $s3Service
    )
    {
    }

    public function __invoke(ProductImageUploaded $productImageUploaded): void
    {
        $this->s3Service->delete($productImageUploaded->getOldImageKey());
    }
}
