# Strata Core Package

## Overview
Primary package root providing the main `Strata` search engine coordinator class and the Laravel service provider. Coordinates segment readers, index resolution, query routing, and framework service registration.

## Interface
- `Strata\Strata`: Main engine coordinator.
  - `public index(string $indexName): StrataBuilder`
  - `public search(string $index, string $query = '', ?string $queryVector = null, array $filters = [], int $limit = 20, int $offset = 0, bool $fastPath = true): array`
  - `public deleteKeys(array $keys, string $index = 'default'): int`
  - `public compact(string $index = 'default', int $targetLevel = 1, ?array $segmentPaths = null): ?string`
  - `public autoCompact(string $index = 'default', ?int $threshold = null): bool`
  - `public getManifest(string $index = 'default', bool $forceReload = false): Manifest`
  - `public deleteIndex(string $index): void`
  - `public getStoragePath(string $index = ''): string`
- `Strata\StrataServiceProvider`: Laravel service provider binding singletons and registering console commands.
  - `public register(): void`
  - `public boot(): void`
- Subdirectories:
  - [Commands](./Commands/README.md) - Artisan management commands for indexing, compaction, and status.
  - [Contracts](./Contracts/README.md) - Interface definitions for tokenizers and embedding providers.
  - [Engine](./Engine/README.md) - Low-level search kernel (binary formats, BM25, WAND, vectors, storage).
  - [Facades](./Facades/README.md) - Static Laravel facade accessor.
  - [Http](./Http/README.md) - HTTP search controllers and API endpoints.
  - [Octane](./Octane/README.md) - Laravel Octane lifecycle event listeners.
  - [Scout](./Scout/README.md) - Laravel Scout engine driver and fluent query builder.

## Invariants
- `Strata::search()` maintains a thread-safe reader cache per segment path to avoid repeated disk opens.
- Manifest state is automatically read or initialized from `manifest.json` under the index storage directory.

## Side Effects
- Reads and writes to the configured filesystem storage directory.
- Manages open stream handles to binary `.seg` files.

## Verification
- Run: `./vendor/bin/phpunit`
