<?php

namespace App\Service;

use Aws\S3\S3Client;

class S3Service
{
    private S3Client $client;

    /**
     * @param string $bucket
     * @param string $region
     */
    public function __construct(
        private readonly string $bucket,
        private readonly string $region
    )
    {
        $this->client = new S3Client([
            'region' => $this->region,
            'version' => 'latest',
        ]);
    }

    /**
     * @param string $filePath
     * @param string $key
     * @return void
     */
    public function upload(string $filePath, string $key): void
    {
        $this->client->putObject([
            'Bucket' => $this->bucket,
            'Key' => $key,
            'SourceFile' => $filePath,
        ]);
    }
}
