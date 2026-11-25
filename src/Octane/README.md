# Octane Integration

## Overview
Laravel Octane runtime integration. Registers lifecycle event listeners to maintain persistent in-memory binary segment handles and pre-warm index dictionaries on worker startup.

## Interface
- `Strata\Octane\StrataOctaneServiceProvider`: Service provider registering Octane worker lifecycle listeners.
  - `public boot(): void`
- Subdirectories:
  - [Listeners](./Listeners/README.md) - Lifecycle event handlers executed during Octane worker boot.

## Invariants
- Listeners attach to Octane events only if the `Laravel\Octane\Events\WorkerStarting` class exists in the runtime environment.

## Side Effects
- Registers event listeners in the Laravel event dispatcher.

## Verification
- Run: `./vendor/bin/phpunit`
