# Vector Quantization & Similarity Engine

## Overview
Dense vector search acceleration using asymmetric 8-bit scalar quantization (int8). Reduces 384-dimensional floating point embeddings from 1,536 bytes down to 384 bytes per vector, enabling cache-resident dot-product similarity calculations.

## Interface
- `Strata\Engine\Vector\DotProduct`: Low-level dot product similarity engine.
  - `public static similarity(string $v1, string $v2, int $dimensions): float`
- `Strata\Engine\Vector\ScalarQuantizer`: Floating-point to signed `int8` vector compression and dequantization.
  - `public quantize(array $vector): string`
  - `public dequantize(string $bytes, int $dimensions): array`

## Invariants
- Quantization normalizes input embeddings to unit L2 length and packs signed 8-bit integers in $[-127, 127]$.
- `DotProduct::similarity()` requires vector byte strings to have lengths matching `$dimensions` bytes exactly.
- Symmetric unit vectors return cosine similarity in range $[-1.0, 1.0]$.

## Side Effects
- None. Pure computational routines operating on in-memory buffers.

## Verification
- Run: `./vendor/bin/phpunit tests/Unit/ScalarQuantizerTest.php`
