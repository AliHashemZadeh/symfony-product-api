<?php

namespace App\Tests\Functional;

use App\Entity\Product;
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
}
