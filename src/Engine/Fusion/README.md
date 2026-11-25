# Rank Fusion Engine

## Overview
Parameter-free hybrid rank aggregation blending ranked candidate sets from distinct retrieval channels (lexical BM25 and dense vector similarity). Implements Reciprocal Rank Fusion (RRF) with configurable smoothing constant $k=60$.

## Interface
- `Strata\Engine\Fusion\ReciprocalRankFusion`: Core rank fusion aggregator.
  - `public __construct(private readonly int $k = 60)`
  - `public fuse(array $rankedLists, int $limit = 20): array`

## Invariants
- Smoothing parameter `$k` must be greater than zero (defaults to 60 per Cormack et al.).
- Scores are computed monotonically using $RRF(d) = \sum_{m} \frac{1}{k + r_m(d)}$.
- Duplicate document keys across input candidate lists are deduplicated and their reciprocal rank weights accumulated.

## Side Effects
- None. Pure in-memory computation with zero filesystem or network operations.

## Verification
- Run: `./vendor/bin/phpunit tests/Unit/ReciprocalRankFusionTest.php`
