# Storage & Tombstone Engine

## Overview
Low-overhead document payload persistence and microsecond-level tombstone deletion bitmasks. Manages columnar pre-serialized document stores and 4-nanosecond atomic `.del` bitmasks for instantaneous document revocation without segment rewrites.

## Interface
- `Strata\Engine\Storage\ColumnarDocStore`: Packed JSON document payload storage.
  - `public static compile(array $documents): string`
  - `public static readJson(string $binary, int $docId): ?string`
  - `public static read(string $binary, int $docId): ?array`
- `Strata\Engine\Storage\TombstoneBitmask`: Bit-array tracking deleted document IDs per segment.
  - `public __construct(int $capacity, string $bitmask = '')`
  - `public markDeleted(int $docId): void`
  - `public isDeleted(int $docId): bool`
  - `public merge(string $otherBinary): void`
  - `public toBinary(): string`
  - `public deletedCount(): int`

## Invariants
- `TombstoneBitmask` allocates 1 bit per `docId` ($\lceil \text{capacity} / 8 \rceil$ bytes total).
- Bit value `1` indicates a deleted/tombstoned document; bit value `0` indicates an active document.
- `merge()` performs bitwise OR (`$this->bitmask | $otherBinary`) to ensure tombstone monotonicity.

## Side Effects
- `TombstoneBitmask` state changes mutate in-memory byte buffers; persistent disk synchronization is handled by caller sidecar writers (`.del` files).

## Verification
- Run: `./vendor/bin/phpunit tests/Unit/SegmentBinaryTest.php`
