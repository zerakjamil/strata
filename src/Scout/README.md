# Laravel Scout Integration

## Overview
Laravel Scout engine driver and fluent search builder. Binds Eloquent models to Strata binary segment indexes, implementing transactional safety via `DB::afterCommit()` lifecycle hooks and atomic `.del` tombstone bitmasks.

## Interface
- `Strata\Scout\StrataEngine`: Full Laravel Scout engine contract implementation.
  - `public update($models): void`
  - `public delete($models): void`
  - `public search(Builder $builder): array`
  - `public paginate(Builder $builder, $perPage, $page): array`
  - `public mapIds($results): Collection`
  - `public map(Builder $builder, $results, $model): Collection`
  - `public lazyMap(Builder $builder, $results, $model): LazyCollection`
  - `public getTotalCount($results): int`
  - `public flush($model): void`
  - `public createIndex($name, array $options = []): void`
  - `public deleteIndex($name): void`
- `Strata\Scout\StrataBuilder`: Fluent query builder supporting hybrid search, vector similarity, and fast-path payload retrieval.
  - `public query(string $query): self`
  - `public withVector(array $vector): self`
  - `public withQuantizedVector(string $int8Bytes): self`
  - `public filter(array $filters): self`
  - `public limit(int $limit): self`
  - `public offset(int $offset): self`
  - `public fast(bool $enable = true): self`
  - `public get(): \Illuminate\Support\Collection|array`

## Invariants
- When an active database transaction is detected (`$conn->transactionLevel() > 0`), updates and deletions are deferred to `$conn->afterCommit($action)`.
- If a database transaction rolls back, deferred index operations are discarded, leaving the filesystem bit-for-bit identical (SHA-256 integrity).
- `delete()` flips tombstone bits in `.del` sidecar bitmasks without altering the underlying immutable `.seg` segment file.

## Side Effects
- Writes incremental segment files (`seg_*.seg`) and `.del` tombstone files in the configured storage path.
- Updates index `manifest.json` on disk.

## Verification
- Run: `./vendor/bin/phpunit tests/Unit/ScoutDriverTest.php tests/Feature/AcidRollbackTest.php`
