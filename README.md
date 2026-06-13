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

## Run Tests

php bin/phpunit

## Run with Docker

```bash
docker compose up --build -d
docker compose exec app php bin/console doctrine:migrations:migrate
```

API:

http://localhost:8000
