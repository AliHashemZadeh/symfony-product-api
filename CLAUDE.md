# CLAUDE.md

## Commands
- Assume the dev stack is already running. If it isn't, ask me to start it. All commands below run inside the `app` container.
- Run tests: `docker compose -f compose.yaml -f compose.dev.yaml --env-file .env.docker exec -T -e APP_ENV=test app bin/phpunit`. PHPUnit fails on deprecations, notices and warnings.
- Static analysis: `docker compose -f compose.yaml -f compose.dev.yaml --env-file .env.docker exec -T app sh -c 'bin/console cache:warmup --env=test && vendor/bin/phpstan analyse --memory-limit=512M'`
- Test DB setup (CI does the same):
  - `docker compose -f compose.yaml -f compose.dev.yaml --env-file .env.docker exec -T app bin/console doctrine:database:create --env=test`
  - `docker compose -f compose.yaml -f compose.dev.yaml --env-file .env.docker exec -T app bin/console doctrine:migrations:migrate --no-interaction --env=test`
- Messenger worker: `docker compose -f compose.yaml -f compose.dev.yaml --env-file .env.docker exec -T worker bin/console messenger:consume async enrichment`

## Tests
Functional tests hit a real migrated MySQL database (`app_test`), not mocks. Make sure it exists and is migrated first.
Each test runs in a rolled-back transaction (dama/doctrine-test-bundle). Don't add manual DB cleanup, and never use TRUNCATE or DDL in tests: they commit implicitly and break isolation.

## Architecture rules
- Money is calculated in integer cents (`Product.price` is stored that way); order and invoice amounts are stored as `DECIMAL(10,2)` strings. Never use floats.
- Controllers handle HTTP only. Product JSON goes through `ProductResponseFactory`; S3 only through `S3Service`.
- Idempotency comes from DB unique constraints (catch `UniqueConstraintViolationException`), not check-then-act.
- `ProductService::decrementStock()` is deliberately a single atomic SQL statement (`UPDATE product SET stock = stock - :q WHERE id = :id AND stock >= :q`) that throws `InsufficientStockException` when 0 rows are affected. This is the guard against overselling under concurrency. Do not refactor it into read-modify-write. It bypasses the ORM, so any already-loaded `Product` entity will have a stale `stock`.

## Git, deployment and secrets
- A push or merge to `main` deploys to production on EC2. Work on branches; never push or merge to `main`.
- Ask before changing `scripts/deploy.sh`, `.github/workflows/symfony.yml`, security groups or port 22. These are deliberate, known trade-offs.
- Real secrets live in gitignored `.env.docker` and `.env.local`. Never print or commit them.

