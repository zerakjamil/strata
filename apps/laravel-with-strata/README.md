# Laravel Showcase — With Strata (`127.0.0.1:8001`)

Laravel 13 comparison application powered by `ayewar/strata` using immutable binary segments and Block-Max WAND pruning over 2,000,000 indexed products.

## Prerequisites

- PHP 8.3+ with `vendor/` installed (`composer install`)
- PostgreSQL 16 (`strata_bench` database, configured in `.env`)
- Prebuilt segment directory at `storage/strata/products/` (symlinked or populated via `php artisan strata:seed` from package root)

## Running Locally

```bash
php artisan serve --host=127.0.0.1 --port=8001
```

Or start both showcase servers from the repository root:

```bash
../../apps/start_laravel_apps.sh
```

## API Endpoints

- `GET /api/health` — Checks Strata manifest availability and PostgreSQL connectivity (returns `200`, or `503` when degraded).
- `GET /api/products/search?q=mechanical+keyboard&limit=10` — Runs `Strata::index('products')->query($q)->filter($filters)->limit($limit)->offset($offset)->fast()->get()`. Supports `status`, `in_stock`, `limit` (`1..100`), `offset` (`>= 0`). Invalid parameter types return `422`.
- `GET /api/products/{id}` — Fetches canonical product metadata from PostgreSQL `strata_bench_products`.

## Verification

```bash
php artisan test
```
