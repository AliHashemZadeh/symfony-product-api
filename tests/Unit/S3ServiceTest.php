<?php

namespace App\Tests\Unit;

use App\Service\S3Service;
use Aws\Command;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class S3ServiceTest extends TestCase
{
    public function testUploadCallsPutObjectAndReturnsKey(): void
    {
        $filePath = tempnam(sys_get_temp_dir(), 's3_test_');
        file_put_contents($filePath, 'test image content');

        $handler = new MockHandler();
        $handler->append(new Result());

        $s3Client = new S3Client([
            'region' => 'eu-central-1',
            'version' => 'latest',
            'credentials' => [
                'key' => 'test-key',
                'secret' => 'test-secret',
            ],
            'handler' => $handler,
        ]);

        $service = new S3Service(
            $s3Client,
            'test-bucket',
            'eu-central-1'
        );

        try {
            $key = $service->upload(
                $filePath,
                'products/test.jpg'
            );

            self::assertSame('products/test.jpg', $key);
        } finally {
            unlink($filePath);
        }
    }

    public function testUploadThrowsExceptionWhenS3Fails(): void
    {
        $filePath = tempnam(sys_get_temp_dir(), 's3_test_');
        file_put_contents($filePath, 'test image content');

        $handler = new MockHandler();

        $handler->append(
            new S3Exception(
                'S3 upload failed',
                new Command('PutObject')
            )
        );

        $s3Client = new S3Client([
            'region' => 'eu-central-1',
            'version' => 'latest',
            'credentials' => [
                'key' => 'test-key',
                'secret' => 'test-secret',
            ],
            'handler' => $handler,
        ]);

        $service = new S3Service(
            $s3Client,
            'test-bucket',
            'eu-central-1'
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to upload file to S3.');

        try {
            $service->upload(
                $filePath,
                'products/test.jpg'
            );
        } finally {
            unlink($filePath);
        }
    }

    public function testGetUrlReturnsPresignedUrl(): void
    {
        $handler = new MockHandler();

        $s3Client = new S3Client([
            'region' => 'eu-central-1',
            'version' => 'latest',
            'credentials' => ['key' => 'test-key', 'secret' => 'test-secret'],
            'handler' => $handler,
        ]);

        $service = new S3Service($s3Client, 'test-bucket', 'eu-central-1');

        $url = $service->getUrl('products/test.jpg');

        self::assertStringStartsWith(
            'https://test-bucket.s3.eu-central-1.amazonaws.com/products/test.jpg',
            $url
        );
        self::assertStringContainsString('X-Amz-Signature', $url);
    }

    public function testDeleteCallsDeleteObject(): void
    {
        $handler = new MockHandler();
        $handler->append(new Result());

        $s3Client = new S3Client([
            'region' => 'eu-central-1',
            'version' => 'latest',
            'credentials' => [
                'key' => 'test-key',
                'secret' => 'test-secret'
            ],
            'handler' => $handler,
        ]);

        $service = new S3Service($s3Client, 'test-bucket', 'eu-central-1');

        $this->expectNotToPerformAssertions();

        $service->delete('products/test.jpg');
    }

    public function testDeleteThrowsExceptionWhenS3Fails(): void
    {
        $handler = new MockHandler();
        $handler->append(
            new S3Exception('S3 delete failed', new Command('DeleteObject'))
        );

        $s3Client = new S3Client([
            'region' => 'eu-central-1',
            'version' => 'latest',
            'credentials' => [
                'key' => 'test-key',
                'secret' => 'test-secret'
            ],
            'handler' => $handler,
        ]);

        $service = new S3Service($s3Client, 'test-bucket', 'eu-central-1');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to delete file from S3.');

        $service->delete('products/test.jpg');
    }
}
