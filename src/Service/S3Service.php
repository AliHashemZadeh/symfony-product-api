<?php

namespace App\Service;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3ClientInterface;
use RuntimeException;

class S3Service
{
    public function __construct(
        private readonly S3ClientInterface $client,
        private readonly string $bucket,
        private readonly string $region
    ) {
    }

    public function upload(string $filePath, string $key): string
    {
        try {
            $this->client->putObject([
                'Bucket' => $this->bucket,
                'Key' => $key,
                'SourceFile' => $filePath,
            ]);
        } catch (S3Exception $e) {
            throw new RuntimeException(
                'Failed to upload file to S3.',
                0,
                $e
            );
        }

        return $key;
    }

    public function getUrl(string $key, int $expiresInSeconds = 3600): string
    {
        $command = $this->client->getCommand('GetObject', [
            'Bucket' => $this->bucket,
            'Key' => $key,
        ]);

        $request = $this->client->createPresignedRequest($command, "+{$expiresInSeconds} seconds");

        return (string) $request->getUri();
    }

    public function delete(string $key): void
    {
        try {
            $this->client->deleteObject([
                'Bucket' => $this->bucket,
                'Key' => $key,
            ]);
        } catch (S3Exception $e) {
            throw new RuntimeException(
                'Failed to delete file from S3.',
                0,
                $e
            );
        }
    }
}
