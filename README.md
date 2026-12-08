# Symfony Product API

A REST API built with Symfony.

## Features

- CRUD operations
- Doctrine ORM
- Service Layer
- Functional Tests
- Unit Tests

## Tech Stack

- PHP 8.x
- Symfony
- Doctrine
- PHPUnit

## Endpoints

GET /products

POST /products

GET /products/{id}

PUT /products/{id}

DELETE /products/{id}

POST /orders

## Request Bodies

Send `Content-Type: application/json`. **`price` is an integer number of cents** (`999` means 9.99); fractional values are rejected.

`POST /products` (all fields required; `PUT /products/{id}` takes any subset):

```json
{"name": "Mug", "price": 999, "stock": 5, "description": "A mug"}
```

`POST /orders` (`quantity` from 1 to 1000):

```json
{"productId": 1, "quantity": 2}
```

Invalid fields return 422, unparseable JSON 400, another content type 415.

## Run Tests

php bin/phpunit

## Run with Docker

```bash
docker compose up --build -d
docker compose exec app php bin/console doctrine:migrations:migrate
```

API:

http://localhost:8000
