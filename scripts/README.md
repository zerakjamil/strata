# Verification Scripts

## Overview
Automated systems-level verification harnesses. Includes the 4 hardest Information Retrieval stress-test challenges and an exhaustive 50-query recall precision verification script evaluated against the 2,000,000-record PostgreSQL dataset.

## Interface
- `hardest_query_challenge.php`: Executes the 4 hardest search query archetypes (stopword explosion, rare needle in 2M rows, relational attribute filters, deep pagination) comparing true PostgreSQL `ts_rank` against Strata BM25 WAND.
- `verify_recall.php`: Evaluates 50 diverse queries against PostgreSQL to assert Top-10 recall and score parity, proving zero false dismissals under Block-Max WAND pruning.

## Invariants
- Connects directly to local PostgreSQL database (`strata_bench`) via PDO.
- Requires pre-compiled binary segments under `storage/strata`.

## Side Effects
- Reads from local PostgreSQL database on port 5432.
- Reads binary `.seg` files from the filesystem.

## Verification
- Run: `php scripts/hardest_query_challenge.php`
- Run: `php scripts/verify_recall.php`
