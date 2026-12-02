# Strata Configuration

## Overview
Default runtime configuration specifications for the Strata search engine package. Published to the host Laravel application via `vendor:publish --tag=strata-config`.

## Interface
- `strata.php`: Configuration array defining storage paths, vector dimensions, RRF constant, worker caching, and LSM compaction thresholds.
  - `path`: Root directory for binary index segments (`storage_path('strata')`).
  - `vector_dimension`: Default dimensionality for dense vector embeddings (default: `384`).
  - `rrf_k`: Smoothing constant for Reciprocal Rank Fusion (default: `60`).
  - `persistent_worker`: Enable in-process segment caching across persistent worker requests.
  - `auto_compact` / `compaction_threshold`: Enable and configure L0 -> L1/L2 compaction threshold (default: `4`).

## Invariants
- Storage path must resolve to a writable directory on the local filesystem.
- Vector dimension must match the output shape of the configured embedding provider.

## Side Effects
- When loaded, provides configuration values accessible via `config('strata.*')`.

## Verification
- Run: `./vendor/bin/phpunit`
