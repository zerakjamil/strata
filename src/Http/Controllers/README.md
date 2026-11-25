# HTTP Controllers

## Overview
HTTP controller layer exposing Strata fast-path search endpoints for direct integration with Laravel HTTP routing, Octane workers, and external API clients.

## Interface
- `Strata\Http\Controllers\StrataSearchController`: Single-action invokable search controller.
  - `public __invoke(Illuminate\Http\Request $request): Illuminate\Http\JsonResponse`

## Invariants
- Query parameter `q` defaults to empty string if omitted.
- Limit parameter `limit` is clamped to $[1, 100]$ to prevent resource exhaustion.
- Returns JSON responses containing `data` array and `meta` execution timing object.

## Side Effects
- Reads query parameters from HTTP request.
- Issues read-only search operations against the configured Strata index.

## Verification
- Run: `./vendor/bin/phpunit tests/Feature/StrataApiControllerTest.php`
