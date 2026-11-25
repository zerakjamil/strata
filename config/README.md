# Strata Configuration

## Overview
Default runtime configuration specifications for the Strata search engine package. Published to the host Laravel application via `vendor:publish --tag=strata-config`.

## Interface
- `strata.php`: Configuration array defining storage paths, index naming, default vector dimensions, and driver defaults.
  - `path`: Root directory for binary index segments (`storage_path('strata')`).
  - `vector_dimension`: Default dimensionality for dense vector embeddings (default: `384`).
  - `scout_driver`: Flag enabling Strata as the active Laravel Scout engine.

## Invariants
- Storage path must resolve to a writable directory on the local filesystem.
- Vector dimension must match the output shape of the configured embedding provider.

## Side Effects
- When loaded, provides configuration values accessible via `config('strata.*')`.

## Verification
- Run: `./vendor/bin/phpunit`
