# Strata Facades

## Overview
Laravel Facade accessor providing static access to the singleton `Strata` search engine instance bound in the Laravel service container.

## Interface
- `Strata\Facades\Strata`: Static facade proxying calls to `Strata\Strata`.
  - `protected static getFacadeAccessor(): string` (returns `\Strata\Strata::class`)

## Invariants
- Resolves the `\Strata\Strata::class` singleton registered by `StrataServiceProvider`.
- Methods invoked statically dispatch directly to the underlying `Strata\Strata` service instance.

## Side Effects
- Delegates execution to `Strata\Strata` which accesses storage and filesystem.

## Verification
- Run: `./vendor/bin/phpunit tests/Feature/StrataSearchTest.php`
