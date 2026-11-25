# Search Engine Kernel

## Overview
Low-level information retrieval kernel implementing binary segment compilation, Block-Max WAND dynamic pruning, BM25 scoring, 8-bit scalar quantization, and reciprocal rank fusion.

## Subdirectories & Boundaries
- [Binary](./Binary/README.md): Segment serialization, memory-mapped binary reading, and manifest state management.
- [Fusion](./Fusion/README.md): Parameter-free Reciprocal Rank Fusion (RRF) hybrid scoring engine.
- [Lexical](./Lexical/README.md): BM25 relevance scoring, text tokenization, and Variable-Byte delta encoding.
- [Storage](./Storage/README.md): Pre-serialized columnar document payloads and 4-nanosecond atomic `.del` tombstone bitmasks.
- [Vector](./Vector/README.md): 8-bit asymmetric scalar quantization and SIMD-compatible dot product calculations.
