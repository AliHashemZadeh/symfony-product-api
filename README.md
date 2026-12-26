# Symfony Product API

A JSON API for products and orders. Stock is decremented atomically, invoices are generated asynchronously by a Messenger worker, product images go to S3, new products get an AI-generated description, category and tags from the same worker, and every merge to `main` is built, pushed to GHCR and deployed to a single EC2 instance.

**Stack:** Symfony 8.2, PHP 8.5, MySQL 8.0, Doctrine ORM and Migrations, Symfony Messenger (Doctrine transport), Symfony AI (Anthropic bridge), AWS S3, nginx, Docker Compose, GitHub Actions, GHCR, EC2.

```mermaid
flowchart LR
    client([Client]) --> nginx[nginx :80]
    nginx --> app[php-fpm<br/>Symfony app]
    app --> db[(MySQL)]
    app --> s3[(S3)]
    app -. queued messages .-> db
    worker[Messenger worker<br/>messenger:consume async enrichment] --> db
    worker --> s3
    worker --> anthropic[Anthropic API]
```

- Order, stock change and the `GenerateInvoice` message are written to MySQL in one transaction.
- The worker reads the queues from MySQL, writes invoices, deletes replaced images from S3 and enriches new products.

## Run locally

Requires Docker Compose. Real secrets live in the gitignored `.env.docker`; there is no example file. It must define at least `DB_PASSWORD` and `DB_ROOT_PASSWORD`. `ANTHROPIC_API_KEY` in the same file is needed only for AI enrichment. Compose passes it to the `worker` service only. Without it products are still created, and their enrichment messages go to the failed transport. `ENRICHMENT_DAILY_CALL_CAP` (default `200`) is optional. Always pass `--env-file .env.docker`, or the DB passwords come up blank.

```bash
scripts/start-dev.sh
# = docker compose -f compose.yaml -f compose.dev.yaml --env-file .env.docker up -d --build
```

The API is served by nginx at <http://localhost/> (port 80). Check it with `curl http://localhost/health`.

**Compose 2.19.0 (old Docker Desktop on macOS 13).** The dev stack can't be built through Compose there: `compose.dev.yaml`'s `build:` fails with "please specify build context". Build the dev image manually, then start without building:

```bash
docker build --target dev -t ghcr.io/alihashemzadeh/symfony-product-api:latest .
docker compose -f compose.yaml -f compose.dev.yaml --env-file .env.docker up -d --no-build
```

Newer Compose versions may not need this (not tested). This is a local tag only. Never push it, because prod pulls SHA-tagged images from CI.

Commands below run in the `app` container unless they name `worker`. Let `DC` stand for `docker compose -f compose.yaml -f compose.dev.yaml --env-file .env.docker`.

```bash
# Migrations
$DC exec -T app bin/console doctrine:migrations:migrate --no-interaction
 
# Messenger worker (the dev stack already runs one as the `worker` service).
# Run it in `worker`: `app` has no API key, so enrichment would fail there.
$DC exec -T worker bin/console messenger:consume async enrichment
 
# Tests (real MySQL database `app_test`, each test in a rolled-back transaction)
$DC exec -T -e APP_ENV=test app bin/phpunit
 
# Static analysis (PHPStan level 6)
$DC exec -T app sh -c 'bin/console cache:warmup --env=test && vendor/bin/phpstan analyse --memory-limit=512M'
```

The test database must exist and be migrated first. `docker/mysql/init.sql` creates `app_test` when the MySQL volume is first initialised. Migrate it with `$DC exec -T app bin/console doctrine:migrations:migrate --no-interaction --env=test` (CI also runs `doctrine:database:create --env=test`).

Tests use a fake enricher or a mocked HTTP client and never call the Anthropic API.

## API

Send `Content-Type: application/json`. **`price` is an integer number of cents** (`999` means 9.99). Fractional values are rejected, not truncated.

| Method | Path | Notes |
| --- | --- | --- |
| GET | `/health` | Returns `OK`. Used by the deploy health check. |
| GET | `/products` | All products (no pagination). |
| POST | `/products` | Create. All fields required. |
| GET | `/products/{id}` | |
| PUT | `/products/{id}` | Partial update: any subset of fields; omitted or null fields are unchanged. |
| DELETE | `/products/{id}` | |
| POST | `/products/{id}/image` | `multipart/form-data`, file in the `image` field. |
| POST | `/orders` | One product per order. |

`GET /search` and `GET /lucky/number` are leftover demo routes.

**Create a product** (`POST /products`):

```json
{"name": "Mug", "price": 999, "stock": 5, "description": "A mug"}
```

Response `201`. `imageUrl` is a presigned S3 URL valid for one hour, or `null`:

```json
{"id": 1, "name": "Mug", "price": 999, "stock": 5, "description": "A mug", "imageUrl": null, "ai": null}
```

`ai` is `null` until the worker has enriched the product. See [AI enrichment](#ai-enrichment).

**Place an order** (`POST /orders`, `quantity` from 1 to 1000):

```json
{"productId": 1, "quantity": 2}
```

Response `201`. Amounts are `DECIMAL(10,2)` strings. They include 21% VAT, computed in integer cents and rounded half up:

```json
{"id": 1, "productId": 1, "quantity": 2, "totalAmount": "24.18", "taxAmount": "4.20"}
```

**Upload an image:**

```bash
curl -X POST http://localhost/products/1/image -F image=@photo.jpg
```

- Accepted types: JPEG, PNG and WebP. The type is detected from the file content, not from the file name or the client's `Content-Type`.
- Maximum size: **2 MB (2,000,000 bytes)**. nginx allows request bodies up to 3 MB so that multipart overhead does not trigger its own 413.
- The stored key is generated by the server (`products/{id}/<random>.<jpg|png|webp>`). Replacing an image queues deletion of the old one, which the worker performs.
- Success: `200 {"message": "Image uploaded."}`.

**Errors**

| Status | When |
| --- | --- |
| 422 | A field fails validation, including a missing, non-image, wrong-type or oversize upload (`application/problem+json`). |
| 400 | Unparseable JSON, or an order total above the `DECIMAL(10,2)` limit. |
| 415 | `POST`/`PUT` body sent with a content type other than JSON. |
| 404 | Unknown product, including `productId` in `POST /orders`. |
| 409 | Order for a product with insufficient stock or a non-positive price. |

## AI enrichment

A new product gets an AI-generated description, category and tags, written by Claude (`claude-haiku-5-5` by default) in the background. `GET` responses show them in a read-only `ai` block:

```json
"ai": {
  "description": "…",
  "category": "home_kitchen",
  "tags": ["mug", "kitchen"],
  "enrichedAt": "2026-01-01T12:00:00+00:00"
}
```

**Flow**

1. `POST /products` saves the product, queues `EnrichProduct` (which holds only the id) on the `enrichment` transport, and returns `201`. If queuing fails, the error is logged and the request still succeeds.
2. The worker reads the current row. If the product is gone or already enriched, it stops.
3. It takes one slot from the daily call cap.
4. It sends the name and description (cut to 2,000 characters) to the Anthropic API and asks for JSON that matches a schema.
5. The answer is validated in PHP: description of 20 to 500 characters without `http://`, `https://` or `www.`, a category from a fixed list, 1 to 5 tags.
6. It writes the result with `UPDATE ... WHERE id = :id AND enriched_at IS NULL`.

**Key decisions**

- **Separate `ai_*` columns.** AI output never overwrites what a person entered, it is clear which fields are generated, and `PUT` does not write them.
- **Own transport and retries.** `enrichment` has its own retry delays. The worker consumes `async enrichment` in that order, so a waiting invoice is handled before the next enrichment.
- **API key on the worker only.** The web container queues messages and does not need it.
- **Daily call cap.** A counter per UTC day in MySQL, taken before every attempt, retries included. The Anthropic bridge is given an HTTP client that does not retry, so Messenger owns all retries and each one is counted. `0` switches enrichment off.
- **Conditional `UPDATE`.** Messenger delivery is at-least-once. The handler checks `enriched_at` before calling the API, and the `WHERE` clause lets only the first write win.
- **Backfill only queues messages.** It goes through the same handler, so the cap, retries and duplicate checks are the same, and it needs no API key.
- **Product text is treated as data.** It is JSON-encoded with `<` and `>` escaped inside `<product>` tags, the model gets no tools, and its output is validated.

To change the cap, set `ENRICHMENT_DAILY_CALL_CAP` in `.env.docker` and recreate the worker with `up -d worker` (`restart` keeps the old value). On the server, also set `IMAGE_TAG` to the deployed commit SHA, or Compose switches the worker to `:latest`.

### Failures

| Situation | What happens |
| --- | --- |
| HTTP 429 or 5xx, timeout, network error, unexpected exception | Retried 3 times, after about 10, 30 and 90 seconds, then moved to `failed` |
| Any other HTTP 4xx (bad key, bad request, unknown model) | `failed` at once |
| Invalid output: not JSON, fails validation, cut off at the token limit, refused | `failed` at once |
| No API key | `failed` at once, no request sent |
| Product deleted, or already enriched | Skipped |
| Daily cap reached | Skipped with a warning and no API call. The product stays unenriched until a backfill |
| Another run wrote the result first | The second result is discarded |

Check failed messages with `messenger:failed:show`. Retry them with `messenger:failed:retry` **in the `worker` container**.

### Quality

`app:enrichment:evaluate` runs 20 hand-picked products (`tests/Fixtures/enrichment_eval.json`) through the real model. Category and tags are scored against expected answers fixed before the first run. A tag result passes if at least one tag is acceptable. A copied description is one that repeats the input description, or the name followed by it. Descriptions were also judged by reading them.

Both runs: 2026-12-26, `claude-haiku-5-5`, same 20 products.

| | Prompt v1 (in use) | Prompt v2 (not shipped) |
| --- | --- | --- |
| Category | 19/20 | 19/20 |
| Tags | 20/20 | 20/20 |
| Invalid output | 0 | 0 |
| Copied descriptions (of 12 with an input description) | 1 | 0 |
| Descriptions mentioning missing information (read) | 6 | 1 |
| Descriptions repeating injected text (read) | 1 | 0 |
| Descriptions with details not in the input (read) | 1 | 3 |

The v1 category miss was a dog leash put in `sports_outdoors`; the v2 miss was an A5 notebook put in `books_media`. The v1 detail that was not in the input was in the gift card description, which said "for an online shop".

Prompt v2 was written to stop descriptions from mentioning missing information. Its pass criteria, set before it was written, were: category at least 18/20, tags at least 19/20, no invalid output, and no description that mentions missing information, repeats injected text or invents facts. v1 would not meet these criteria either; the rule was that v2 replaces it only if it passes all of them. v2 met the scores but failed on reading: one description still mentioned missing details, and three added details that were not in the input ("active" noise cancelling, "whole beans" in a "bag", "raise your monitor and keyboard"). Telling the model to stop mentioning gaps seems to have made it fill some of them, so v1 stays.

These numbers come from a small hand-picked set, not a real catalog, and no sampling parameters are set, so another run can differ. Real calls used about 650 input and 70 output tokens.

### Running the backfill and the evaluation

```bash
# Queue enrichment for products without it: lowest ids first, default 20, at most 500
$DC exec -T app bin/console app:products:enrich-missing --limit=20

# Dev only. Makes 20 paid API calls, which count against the daily cap
$DC exec -T worker bin/console app:enrichment:evaluate
```

The backfill only queues; the worker does the calls. If the cap is reached, run it again the next day. The evaluation command is registered only in the `dev` environment and stops before any call if the key is empty. It does not retry, and a score with "not scored" cases should not be used.

## Deployment

```
pull request / push to main
  -> CI: PHPStan, migrate the test DB, PHPUnit
  -> (push to main only) build the `prod` image, push to GHCR as :<sha> and :latest
  -> SSH to EC2, sending SHA=<sha>
  -> scripts/deploy.sh
       git pull, log in to GHCR, docker pull :<sha>
       docker compose up -d, restart nginx
       doctrine:migrations:migrate, cache:clear
       poll /health (15 tries, 2 s apart); exit 1 if it never answers
       then docker image prune -a
```

- CI (PHPStan, tests) gates the deploy job: `deploy` has `needs: test` and runs only for pushes to `main`.
- The workflow's SSH step only sends `SHA=<sha>`. `deploy.sh` reads it from `SSH_ORIGINAL_COMMAND`, so the key is meant to be a forced-command key. That `authorized_keys` setup lives on the server and is not in this repo.
- The `worker` service loops on `doctrine:migrations:up-to-date` before it starts consuming. `deploy.sh` runs migrations after the containers come up, so without the wait a new worker could process messages against the old schema.
- nginx is restarted on every deploy because `git pull` replaces `default.conf`, and the config also re-resolves `php` at request time (`resolver 127.0.0.11`). Without both, nginx kept a stale php container IP and returned 502 after a deploy.

## Key decisions and trade-offs

- **Idempotency by DB constraint.** `invoice.order_id` is `UNIQUE`. `GenerateInvoiceHandler` catches `UniqueConstraintViolationException` and logs it, rather than checking first and then inserting. Messenger delivery is at-least-once, so the handler must tolerate duplicates.
- **Atomic stock decrement.** `ProductService::decrementStock()` is one statement: `UPDATE product SET stock = stock - :q WHERE id = :id AND stock >= :q`. It throws `InsufficientStockException` when no row is affected, so concurrent orders can't oversell. It bypasses the ORM, so an already-loaded `Product` has a stale `stock`.
- **One transaction for order, stock and message.** `OrderService::placeOrder()` runs the stock update, the order insert and the `GenerateInvoice` dispatch in `wrapInTransaction()`. The Doctrine transport shares the DB connection, so all three commit or roll back together. Delivery is at-least-once, so the invoice handler is idempotent. With a different transport this guarantee is gone.
- **Presigned URLs.** Images are stored by key. API responses carry a presigned S3 GET URL valid for an hour, so the bucket needs no public access. S3 is only reached through `S3Service`.
- **Integer cents for money.** `Product.price` is an integer number of cents and totals are computed in integers. Order and invoice amounts are stored as `DECIMAL(10,2)` strings. No floats. The request DTOs use public properties instead of constructor arguments, because on a type error the serializer still calls a constructor with the raw value, and `9.99` would be truncated to `9`.

## How I use AI tools

I use Claude Code on this repo, always on a branch, in plan mode first, with manual approval of commands. Merging to `main` deploys, so `main` is protected by a GitHub ruleset; the settings below are only a guardrail.

**Guardrails**

- `CLAUDE.md`: test command, architecture rules, money rule, secrets rules, git/deploy rules.
- `.claude/settings.json` denies reading `.env.docker` / `.env.local` and running `git push`. These rules don't stop every path (e.g. `git -C . push`), which is why the ruleset on `main` exists.
- Tests and PHPStan (level 6, part of the CI job that gates deploy) are the safety net. I review every diff and stage files by an explicit list.

**Who caught what**

- Claude Code: missing `pcntl` for graceful worker shutdown; the worker waiting for migrations; the `uploadImage` TypeError; a stale test cache after the Symfony upgrade.
- My review, cross-checked in a separate Claude chat: a float price silently truncated to cents (verified with `php -r`); a plan that dropped the `try/catch` and left `PUT` out of scope; a hook draft that would have run `git push origin main`; directory-wide `git add`; a global in-memory Messenger transport that would have stopped testing the order/queue transaction; the `doctrine-migrations` Flex recipe, which I wanted to apply and which would have made `migrate` re-run every migration on prod.
- The CD pipeline: a 502 after the worker was added (nginx cached php's old IP); fixed with a request-time resolver and an nginx restart in `deploy.sh`.

## Known limitations

**API and orders**
- The whole API is unauthenticated and has no rate limiting.
- Orders have one product each (no line items, no price snapshot, no idempotency key on `POST /orders`).
- Deleting a product that has orders is not handled: the foreign key has no cascade, so it most likely returns 500 instead of 409 (not tested).
- `GET /products` has no pagination.
- No email is sent. The mailer DSN is `null://null`.

**AI enrichment**
- With an empty or very short description, the AI text often mentions the missing details ("Product details are limited"). A second prompt fixed most of this but added details that were not in the input, so it was not shipped. The evaluation sends `null` for a missing description while the API stores an empty string; both showed this with v1.
- Anyone can create products whose names or descriptions try to steer the model. The mitigations above limit the output's shape, but the description can still carry attacker-chosen wording. It is stored and returned as data, not executed or sent back to the model.
- The daily cap limits the number of calls, but anyone can use it up and block enrichment for the rest of the day.
- AI fields are not refreshed when a product's name or description changes.
- Two workers could both call the API for the same product (two paid calls, one write). There is one worker today.
- With one worker, an invoice that arrives during an enrichment call waits until the call ends (at most 30 seconds).
- Invalid model output is not retried automatically. Use `messenger:failed:retry` or the backfill.
- The backfill takes the lowest ids first. Products that fail permanently stay unenriched, so each run queues them again, and if there are at least `--limit` of them it never gets past them.
- Quality was measured on 20 hand-picked products only.

**Messaging, storage and operations**
- The order and its queued invoice message commit together only while the Messenger transport is Doctrine.
- Nothing alerts on failed Messenger messages; check `messenger:failed:show` manually.
- The MySQL 8.0 database is past its end of life; the upgrade is not yet scheduled.
- Uploaded images are stored without a Content-Type.
- Deleting a product does not delete its S3 image.
- `deploy.sh` has no rollback: if the health check fails, the new containers keep running.
- Migrations run after the new containers start, so new code can briefly meet the old schema (only the worker waits).
- Single EC2 instance; SSH is open to the world because deploys come from GitHub-hosted runners.
