<?php

namespace App\Tests\Functional;

use App\Entity\Product;
use App\Message\ProductImageUploaded;
use App\Repository\ProductRepository;
use App\Service\S3Service;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;

class ProductImageUploadTest extends WebTestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
    private const GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    /** @var list<string> */
    private array $tempFiles = [];

    /** @var list<string> */
    private array $uploadedKeys = [];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();

        $uploadedKeys = &$this->uploadedKeys;
        $s3 = $this->createStub(S3Service::class);
        $s3->method('upload')->willReturnCallback(static function (string $path, string $key) use (&$uploadedKeys): string {
            $uploadedKeys[] = $key;

            return $key;
        });
        static::getContainer()->set(S3Service::class, $s3);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function testMissingFileIsRejected(): void
    {
        $id = $this->persistProduct();

        $this->client->request('POST', "/products/$id/image");

        $this->assertResponseStatusCodeSame(422);
        $this->assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $this->assertNothingUploaded($id);
    }

    public function testFileUnderTheWrongFieldNameIsRejected(): void
    {
        $id = $this->persistProduct();

        $this->client->request('POST', "/products/$id/image", [], ['file' => $this->upload(base64_decode(self::PNG), 'a.png', 'image/png')]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertNothingUploaded($id);
    }

    public function testNonImageIsRejectedEvenWithImageNameAndMimeType(): void
    {
        $id = $this->persistProduct();

        $this->client->request('POST', "/products/$id/image", [], ['image' => $this->upload('<?php echo 1;', 'evil.jpg', 'image/jpeg')]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $this->assertSame(['image'], array_column(json_decode($this->client->getResponse()->getContent(), true)['violations'], 'propertyPath'));
        $this->assertNothingUploaded($id);
    }

    public function testImageOfAnotherTypeIsRejected(): void
    {
        $id = $this->persistProduct();

        $this->client->request('POST', "/products/$id/image", [], ['image' => $this->upload(base64_decode(self::GIF), 'a.gif', 'image/gif')]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertNothingUploaded($id);
    }

    public function testOversizeImageIsRejected(): void
    {
        $id = $this->persistProduct();
        $content = base64_decode(self::PNG).str_repeat("\0", 2 * 1024 * 1024);

        $this->client->request('POST', "/products/$id/image", [], ['image' => $this->upload($content, 'big.png', 'image/png')]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertNothingUploaded($id);
    }

    public function testUnknownProductReturns404(): void
    {
        $this->client->request('POST', '/products/999999/image', [], ['image' => $this->upload(base64_decode(self::PNG), 'a.png', 'image/png')]);
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('POST', '/products/999999/image');
        $this->assertResponseStatusCodeSame(404);

        $this->assertSame([], $this->uploadedKeys);
    }

    public function testFirstUploadStoresImageAndDispatchesNothing(): void
    {
        $id = $this->persistProduct();
        $before = $this->queuedRemovals();

        // The client-supplied name and extension must not reach the key.
        $this->client->request('POST', "/products/$id/image", [], ['image' => $this->upload(base64_decode(self::PNG), 'photo.php', 'text/x-php')]);

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $this->uploadedKeys);
        $this->assertMatchesRegularExpression('#^products/'.$id.'/[0-9a-f]{32}\.png$#', $this->uploadedKeys[0]);
        $this->assertSame($this->uploadedKeys[0], $this->reloadProduct($id)->getImageKey());
        $this->assertSame($before, $this->queuedRemovals());
    }

    public function testReplacingAnImageQueuesDeletionOfTheOldOne(): void
    {
        $id = $this->persistProduct('products/1/old.png');
        $before = $this->queuedRemovals();

        $this->client->request('POST', "/products/$id/image", [], ['image' => $this->upload(base64_decode(self::PNG), 'new.png', 'image/png')]);

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $this->uploadedKeys);
        $this->assertSame($this->uploadedKeys[0], $this->reloadProduct($id)->getImageKey());
        $this->assertSame([...$before, 'products/1/old.png'], $this->queuedRemovals());
    }

    private function assertNothingUploaded(int $id): void
    {
        $this->assertSame([], $this->uploadedKeys);
        $this->assertNull($this->reloadProduct($id)->getImageKey());
    }

    private function upload(string $content, string $clientName, string $clientMimeType): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'img_');
        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return new UploadedFile($path, $clientName, $clientMimeType, null, true);
    }

    /**
     * Old image keys waiting on the Doctrine "async" transport (rolled back with the test).
     *
     * @return list<string>
     */
    private function queuedRemovals(): array
    {
        $keys = [];
        $transport = static::getContainer()->get('messenger.transport.async');
        $this->assertInstanceOf(ListableReceiverInterface::class, $transport);

        foreach ($transport->all() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof ProductImageUploaded) {
                $keys[] = $message->getOldImageKey();
            }
        }

        return $keys;
    }

    private function reloadProduct(int $id): Product
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->clear();

        return static::getContainer()->get(ProductRepository::class)->find($id);
    }

    private function persistProduct(?string $imageKey = null): int
    {
        $product = (new Product())
            ->setName('Fixture Product')
            ->setPrice(100)
            ->setStock(1)
            ->setDescription('Fixture description')
            ->setImageKey($imageKey);

        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->persist($product);
        $entityManager->flush();

        return $product->getId();
    }
}
