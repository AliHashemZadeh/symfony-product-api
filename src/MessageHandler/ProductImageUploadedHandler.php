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
        throw new \RuntimeException('Test failure');
        $this->s3Service->delete($productImageUploaded->getOldImageKey());
    }
}
