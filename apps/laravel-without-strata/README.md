# Laravel Showcase — Without Strata (`127.0.0.1:8002`)

Laravel 13 baseline comparison application querying PostgreSQL 16 directly without Strata (no binary segments or Block-Max WAND index).

## Prerequisites

- PHP 8.3+ with `vendor/` installed (`composer install`)
- PostgreSQL 16 (`strata_bench` database with `strata_bench_products`, configured in `.env`)

## Running Locally

```bash
php artisan serve --host=127.0.0.1 --port=8002
```

Or start both showcase servers from the repository root:

```bash
../../apps/start_laravel_apps.sh
```

## API Endpoints

- `GET /api/health` — Checks PostgreSQL connectivity and `strata_bench_products` row count (returns `200`, or `503` when degraded).
- `GET /api/products/search?q=mechanical+keyboard&limit=10` — Unranked PostgreSQL GIN `plainto_tsquery` query (`@@`) with `ORDER BY id ASC` (falls back to escaped `ILIKE` only when `to_tsquery` yields zero tokens).
- `GET /api/products/search-ranked?q=mechanical+keyboard&limit=10` — Ranked PostgreSQL GIN + `ts_rank(...)` sort (`ORDER BY rank_score DESC, id ASC`) demonstrating heap-fetch/ranking cost without Block-Max WAND. Empty `q` returns `data: []` with `ranked: false`.
- `GET /api/products/{id}` — Fetches product record directly from PostgreSQL.

## Verification

```bash
php artisan test
```
