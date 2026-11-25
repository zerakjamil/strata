# tests

Automated verification suite for the Strata hybrid search engine.

## Subdirectories

- `Feature/`: End-to-end integration tests including ACID rollback proofs (`AcidRollbackTest.php`), autonomous LSM-tree compaction (`AutonomousCompactionTest.php`), multi-index isolation (`StrataMultiIndexTest.php`), and HTTP endpoints.
- `Unit/`: Low-level algorithmic tests for BM25 scoring, Block-Max WAND, scalar vector quantization, Variable-Byte postings, and binary segment parsing.
- `Benchmarks/`: Automated recall verification suites.

## Execution

```bash
./vendor/bin/phpunit
```
