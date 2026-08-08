<?php

namespace App\Service;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3ClientInterface;
use RuntimeException;

class S3Service
{
    /**
     * @param S3ClientInterface $client
     * @param string $bucket
     * @param string $region
     */
    public function __construct(
        private readonly S3ClientInterface $client,
        private readonly string $bucket,
        private readonly string $region
    ) {
    }

    /**
     * @param string $filePath
     * @param string $key
     * @return string
     */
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

    /**
     * @param string $key
     * @param int $expiresInSeconds
     * @return string
     */
    public function getUrl(string $key, int $expiresInSeconds = 3600): string
    {
        $command = $this->client->getCommand('GetObject', [
            'Bucket' => $this->bucket,
            'Key' => $key,
        ]);

        $request = $this->client->createPresignedRequest($command, "+{$expiresInSeconds} seconds");

        return (string) $request->getUri();
    }
}
