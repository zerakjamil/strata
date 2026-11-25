# Octane Lifecycle Listeners

## Overview
Event listeners integrated with Laravel Octane's application lifecycle. Pre-warms memory-mapped binary segment file descriptors and stride dictionaries during worker boot to eliminate cold-start latency on subsequent HTTP requests.

## Interface
- `Strata\Octane\Listeners\WarmStrataIndexOnWorkerStart`: Worker start event listener.
  - `public handle(mixed $event): void`

## Invariants
- Pre-warming runs only during worker start (`WorkerStarting` event) or table bootstrapping.
- Errors during pre-warming log gracefully without preventing worker startup.

## Side Effects
- Opens `.seg` binary segment streams into memory caches on the persistent Octane worker process.

## Verification
- Run: `./vendor/bin/phpunit`
