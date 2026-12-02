# Binary Engine

## Overview
Binary segment serialization, memory-mapped/stream reading, and manifest management for immutable `.seg` search segments. Implements Block-Max WAND dynamic score pruning and zero-allocation galloping two-pointer postings intersection over packed 32-bit docID and 8-bit frequency arrays.

## Interface
- `Strata\Engine\Binary\Manifest`: Manifest state container tracking segment paths, doc counts, and generational index versioning.
  - `public save(string $manifestPath): void`
  - `public addSegment(string $segmentPath, int $docCount, int $level = 0): void`
- `Strata\Engine\Binary\SegmentHeader`: Fixed 128-byte binary segment header (`STRATA_SEG_V1\0` magic bytes) storing 64-bit offsets and lengths for dictionary, postings, vector, docstore, and tombstone sections.
  - `public toBinary(): string`
- `Strata\Engine\Binary\SegmentReader`: High-throughput binary reader executing lexical and vector candidate scoring.
  - `public search(string $query = '', ?string $queryVector = null, array $filters = [], int $limit = 20, int $offset = 0, bool $fastPath = true, float &$sharedTheta = 0.0): array`
  - `public isDeleted(int $docId): bool`
  - `public markDeletedByDocId(int $docId): void`
  - `public findDocIndexByKey(string|int $key): ?int`
  - `public close(): void`
- `Strata\Engine\Binary\SegmentWriter`: Compiles document arrays into structured `.seg` binary segments containing stride dictionaries, packed postings, quantized vectors, and columnar payloads.
  - `public write(string $filePath, array $documents, int $vectorDimension = 384): SegmentHeader`

## Invariants
- `SegmentHeader::MAGIC` must equal `STRATA_SEG_V1\0` on all valid segments.
- Postings lists on disk are strictly sorted in ascending `docId` order to guarantee correctness of galloping exponential searches (`$jump <<= 1`).
- Segments are immutable once written; deletions must be recorded via `.del` bitmask sidecars or the in-memory tombstone bitmask.

## Side Effects
- `SegmentWriter::write()` creates and overwrites `.seg` files on disk.
- `SegmentReader::markDeletedByDocId()` appends or updates atomic `.del` bitmask files on the filesystem.
- `SegmentReader` opens file descriptors via `fopen` in binary read mode (`rb`).

## Verification
- Run: `./vendor/bin/phpunit tests/Unit/SegmentBinaryTest.php`
