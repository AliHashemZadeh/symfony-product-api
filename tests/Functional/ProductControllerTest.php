<?php

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ProductControllerTest extends WebTestCase
{
    public function testGetProducts(): void
    {
        $client = static::createClient();
        $client->request('GET', '/products');

        $this->assertResponseIsSuccessful();
        $this->assertResponseFormatSame('json');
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
                'price' => 2500,
                'description' => 'test description'
            ])
        );

        $this->assertResponseStatusCodeSame(201);
    }

    public function testShowProductReturn404(): void
    {
        $client = static::createClient();

        $client->request('GET', '/products/999999');

        $this->assertResponseStatusCodeSame(404);
    }
}
