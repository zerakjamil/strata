# Strata Artisan Commands

## Overview
Console management commands providing CLI interfaces for database indexing, synthetic dataset generation, index compaction, status inspection, and comparative latency benchmarking.

## Interface
- `Strata\Commands\StrataIndexCommand` (`strata:index`): Compiles database records into immutable binary `.seg` segments.
  - `public handle(Strata $strata): int`
- `Strata\Commands\StrataCompactCommand` (`strata:compact`): Consolidates fragmented delta segments into master segments.
  - `public handle(Strata $strata): int`
- `Strata\Commands\StrataStatusCommand` (`strata:status`): Inspects active segment manifests, total documents, and storage metrics.
  - `public handle(Strata $strata): int`
- `Strata\Commands\StrataSeedCommand` (`strata:seed`): Seeds database with synthetic product records using batched SQL statements.
  - `public handle(): int`
- `Strata\Commands\StrataBenchmarkCommand` (`strata:benchmark`): Runs head-to-head latency comparisons against PostgreSQL GIN.
  - `public handle(): int`

## Invariants
- Commands resolve the configured `Strata` instance from the Laravel service container.
- `strata:compact` writes the consolidated segment atomically before updating `manifest.json`.

## Side Effects
- Reads and writes to the configured index storage directory (`storage/strata`).
- Performs batched database reads and writes via PDO when seeding or indexing.

## Verification
- Run: `./vendor/bin/phpunit`
