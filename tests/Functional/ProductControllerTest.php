<?php

namespace App\Tests\Functional;

use App\Entity\Product;
use App\Repository\ProductRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ProductControllerTest extends WebTestCase
{
    public function testGetProducts(): void
    {
        $client = static::createClient();

        $product = (new Product())
            ->setName('Fixture Product')
            ->setPrice(100)
            ->setStock(1)
            ->setDescription('Fixture description');

        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->persist($product);
        $entityManager->flush();

        $client->request('GET', '/products');

        $this->assertResponseIsSuccessful();
        $this->assertResponseFormatSame('json');

        $data = json_decode($client->getResponse()->getContent(), true);

        $this->assertIsArray($data);
        $this->assertNotEmpty($data);

        $this->assertArrayHasKey('id', $data[0]);
        $this->assertArrayHasKey('name', $data[0]);
        $this->assertArrayHasKey('price', $data[0]);
        $this->assertArrayHasKey('stock', $data[0]);
        $this->assertArrayHasKey('description', $data[0]);
        $this->assertArrayHasKey('imageUrl', $data[0]);
    }

    public function testStoreProduct(): void
    {
        $client = static::createClient();

        $client->request(
            'POST',
            '/products',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode([
                'name' => 'MacBook',
                'price' => 2500000,
                'stock' => 2,
                'description' => 'test description'
            ])
        );

        $this->assertResponseStatusCodeSame(201);
        $this->assertResponseFormatSame('json');

        $data = json_decode($client->getResponse()->getContent(), true);

        $this->assertArrayHasKey('id', $data);
        $this->assertSame('MacBook', $data['name']);
        $this->assertSame(2500000, $data['price']);
        $this->assertSame(2, $data['stock']);
        $this->assertSame('test description', $data['description']);
        $this->assertNull($data['imageUrl']);
    }

    public function testShowProductReturns404(): void
    {
        $client = static::createClient();

        $client->request('GET', '/products/999999');

        $this->assertResponseStatusCodeSame(404);
    }

    #[DataProvider('invalidCreateBodies')]
    public function testInvalidProductIsRejected(string $body, int $status): void
    {
        $client = static::createClient();
        $before = static::getContainer()->get(ProductRepository::class)->count([]);

        $this->sendJson($client, 'POST', '/products', $body);

        $this->assertResponseStatusCodeSame($status);
        $this->assertSame($before, static::getContainer()->get(ProductRepository::class)->count([]));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function invalidCreateBodies(): iterable
    {
        $valid = ['name' => '"MacBook"', 'price' => '999', 'stock' => '2', 'description' => '"d"'];
        // Values are raw JSON: json_encode(10.0) would emit 10.
        $json = static fn (array $fields): string => '{'.implode(',', array_map(
            static fn (string $key, string $value): string => '"'.$key.'":'.$value,
            array_keys($fields),
            $fields
        )).'}';

        foreach (['9.99', '10.0', '"999"', '0', '-1'] as $price) {
            yield 'price '.$price => [$json(['price' => $price] + $valid), 422];
        }

        yield 'negative stock' => [$json(['stock' => '-1'] + $valid), 422];
        yield 'blank name' => [$json(['name' => '"  "'] + $valid), 422];

        foreach (array_keys($valid) as $field) {
            yield 'missing '.$field => [$json(array_diff_key($valid, [$field => true])), 422];
        }

        yield 'empty object' => ['{}', 422];
        yield 'invalid JSON' => ['{', 400];
        yield 'empty body' => ['', 400];
    }

    public function testZeroStockIsAccepted(): void
    {
        $client = static::createClient();

        $this->sendJson($client, 'POST', '/products', '{"name":"MacBook","price":1,"stock":0,"description":""}');

        $this->assertResponseStatusCodeSame(201);
    }

    public function testValidationErrorNamesTheFieldWithoutDebug(): void
    {
        $client = static::createClient(['debug' => false]);

        $this->sendJson($client, 'POST', '/products', '{"name":"MacBook","price":-1,"stock":2,"description":"d"}');

        $this->assertResponseStatusCodeSame(422);
        $data = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayNotHasKey('trace', $data);
        $this->assertSame(['price'], array_column($data['violations'], 'propertyPath'));
    }

    #[DataProvider('invalidUpdateBodies')]
    public function testInvalidUpdateIsRejected(string $body): void
    {
        $client = static::createClient();
        $id = $this->persistProduct();

        $this->sendJson($client, 'PUT', '/products/'.$id, $body);

        $this->assertResponseStatusCodeSame(422);
        $product = static::getContainer()->get(ProductRepository::class)->find($id);
        $this->assertSame(100, $product->getPrice());
        $this->assertSame(1, $product->getStock());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidUpdateBodies(): iterable
    {
        foreach (['9.99', '10.0', '"999"', '-1'] as $price) {
            yield 'price '.$price => ['{"price": '.$price.'}'];
        }

        yield 'negative stock' => ['{"stock": -1}'];
    }

    public function testPartialUpdateChangesOnlyTheSentField(): void
    {
        $client = static::createClient();
        $id = $this->persistProduct();

        $this->sendJson($client, 'PUT', '/products/'.$id, '{"stock": 0}');

        $this->assertResponseIsSuccessful();
        $data = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame(0, $data['stock']);
        $this->assertSame(100, $data['price']);
        $this->assertSame('Fixture Product', $data['name']);
        $this->assertSame('Fixture description', $data['description']);
    }

    private function sendJson(KernelBrowser $client, string $method, string $uri, string $body): void
    {
        $client->request($method, $uri, [], [], ['CONTENT_TYPE' => 'application/json'], $body);
    }

    private function persistProduct(): int
    {
        $product = (new Product())
            ->setName('Fixture Product')
            ->setPrice(100)
            ->setStock(1)
            ->setDescription('Fixture description');

        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->persist($product);
        $entityManager->flush();

        return $product->getId();
    }
}
