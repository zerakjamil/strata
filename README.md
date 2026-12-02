<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="art/strata-lockup-dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="art/strata-lockup-light.svg">
    <img src="art/strata-lockup-light.svg" alt="Strata" width="540">
  </picture>
</p>

# Strata

Embedded hybrid search engine for Laravel. Sub-millisecond in-process kernel retrieval and low-millisecond query execution over millions of records via immutable binary segments and persistent runtimes.

## Benchmarks

Tested on 2,000,000 PostgreSQL records (`strata_bench_products`) across 20 binary segments (1.2 GB) on Apple Silicon (ARM64) and Linux x86_64.

*Note: Reproduction of benchmarks against PostgreSQL requires seeding test data and compiling segments via `php artisan strata:seed && php artisan strata:index`.*

### Concurrency

<p align="center">
  <img src="art/benchmark-throughput.svg" alt="Concurrency Saturation" width="880">
</p>

| Engine | Throughput | Median (p50) | p95 | Errors |
| :--- | ---: | ---: | ---: | ---: |
| **Strata** | **1,468 req/s** | **19.8 ms** | **28.2 ms** | 0.00% |
| **PostgreSQL 16 (GIN)** | 59.5 req/s | 497.6 ms | 548.5 ms | 0.00% |

*Prerequisite: Start the benchmark HTTP server via `php demo/strata-server.php` before executing k6.*

```bash
k6 run --duration 10s --vus 50 benchmarks/k6_strata.js
```

### Ranked Search Latency

Head-to-head against PostgreSQL relevance ranking (`ORDER BY ts_rank(...) DESC`):

<p align="center">
  <img src="art/benchmark-hardest-queries.svg" alt="Ranked Search Latency" width="880">
</p>

| Query | PostgreSQL (`ts_rank`) | Strata (BM25 WAND) | Speedup |
| :--- | ---: | ---: | ---: |
| `"mechanical keyboard edition"` | 2,025.0 ms | **74.8 ms** | **27.1×** |
| `"wireless mouse repudiandae"` | 131.0 ms | **2.8 ms** | **46.1×** |
| `"ergonomic chair"` (active, >\$500) | 1,539.5 ms | **25.4 ms** | **60.6×** |
| `"wireless keyboard"` (offset 100) | 1,210.3 ms | **21.7 ms** | **55.9×** |

```bash
php scripts/hardest_query_challenge.php
```

See [benchmarks/COMPETITIVE_ANALYSIS.md](benchmarks/COMPETITIVE_ANALYSIS.md) for full empirical benchmarks against PostgreSQL 16 GIN, SQLite 3 FTS5, and Laravel Scout Database Driver across 2,000,000 live product documents.

## Installation

```bash
composer require ayewar/strata
```

## Configuration

Publish the package configuration file:

```bash
php artisan vendor:publish --tag=strata-config
```

Key configuration directives in `config/strata.php`:

| Directive | Default | Description |
| :--- | :--- | :--- |
| `path` | `storage_path('strata')` | Root filesystem directory for binary segment files (`.seg`) and manifests |
| `auto_compact` | `true` | Enables autonomous in-process LSM compaction post-commit during Scout model writes |
| `compaction_threshold` | `4` | Segment threshold triggering automatic L0-to-L1 consolidation |
| `persistent_worker` | `true` | Retains open segment handles in memory under Laravel Octane & FrankenPHP |
| `vector_dimension` | `384` | Dimensional length for dense vector embeddings |
| `rrf_k` | `60` | Smoothing constant $k$ for Reciprocal Rank Fusion hybrid scoring |

## Usage

### Fast-Path Search

Chaining `->fast()` projects pre-serialized JSON records directly from segment memory without database re-querying. Omitting `->fast()` returns lightweight projections containing matched IDs and scores (`['id' => ..., '_score' => ...]`).

```php
use Strata\Facades\Strata;

$results = Strata::index('products')
    ->query('mechanical keyboard')
    ->filter(['status' => 'active'])
    ->fast()
    ->limit(10)
    ->get();
```

### Hybrid Vector Search

```php
use Strata\Facades\Strata;

// 384-dimensional dense float vector embedding
$denseVector = [0.023, -0.045, 0.118, /* ... 384 floats */];

// Blends lexical BM25 scoring with int8 quantized embeddings via Reciprocal Rank Fusion
$results = Strata::index('products')
    ->query('ergonomic mechanical keyboard')
    ->withVector($denseVector)
    ->filter(['status' => 'active'])
    ->fast()
    ->limit(10)
    ->get();
```

### Laravel Scout

Configure the Scout driver:

```env
SCOUT_DRIVER=strata
```

Implement `Searchable` on your Eloquent model. The methods `toSearchableFilters()` and `toSearchableVector()` are optional Strata extension hooks detected dynamically during indexing:

```php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Scout\Searchable;

class Product extends Model
{
    use Searchable;

    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'price' => (float) $this->price,
        ];
    }

    public function toSearchableFilters(): array
    {
        return [
            'status' => $this->status,
        ];
    }

    public function toSearchableVector(): ?array
    {
        return $this->embedding_vector; // 384-dimensional float array or null
    }
}

// Bulk index records
Product::all()->searchable();

// Paginated ranked search
$products = Product::search('ergonomic chair')->paginate(20);

// Deletes model and marks index tombstone bitmask
$product->delete();
```

## Artisan Commands

| Command | Description |
| :--- | :--- |
| `php artisan strata:index {--table=strata_bench_products} {--segment-size=100000}` | Compiles benchmark table records into immutable `.seg` binary segments (models use Scout) |
| `php artisan strata:compact {index=default} {--target-level=2}` | Consolidates fragmented delta segments into master segments |
| `php artisan strata:status {index=default}` | Displays active segment hierarchy, levels, document counts, and disk usage |
| `php artisan strata:benchmark {--iterations=500} {--query="mechanical keyboard"}` | Runs comparative latency tests against PostgreSQL GIN |
| `php artisan strata:seed {--target=2000000} {--chunk=5000} {--drop}` | Generates high-volume synthetic test records |

## Architecture

- **Block-Max WAND**: Dynamic score upper-bound pruning ($U_t = \text{IDF}_t \times (k_1 + 1)$ with $k_1 = 1.2$) skips low-scoring postings blocks in multi-term queries while guaranteeing exact top-$k$ recall parity.
- **Galloping Postings Walk**: Evaluates strictly-ordered docIDs with exponential leaps (`$jump <<= 1`), eliminating per-query hash map allocations.
- **Quantized Vector Search**: Int8 asymmetric scalar quantization with 4-way unrolled integer dot products, blended via Reciprocal Rank Fusion ($k=60$).
- **Autonomous LSM Compaction**: Merges fragmented L0 delta segments into L1 consolidated segments when segment threshold is reached (default: 4), promoting to L2 master segments post-commit without cron overhead.
- **ACID Transaction Safety**: Defers segment flushes, bitmask tombstones, and auto-compaction to `DB::afterCommit()`. Aborted transactions maintain bit-for-bit SHA-256 equivalence with pre-transaction state.
- **In-Process Segments**: Zero external daemon dependencies; operates on binary segment streams in OS page cache.

### Research Foundations

- **WAND & Block-Max WAND**: Broder et al., *"Efficient Query Evaluation using a Two-Level Retrieval Process"* (CIKM 2003); Ding & Suel, *"Faster Top-$k$ Document Retrieval Using Block-Max Indexes"* (SIGIR 2011).
- **Okapi BM25**: Robertson & Zaragoza, *"The Probabilistic Relevance Framework: BM25 and Beyond"* (*Foundations and Trends in Information Retrieval*, 2009).
- **Reciprocal Rank Fusion**: Cormack, Clarke & Büttcher, *"Reciprocal Rank Fusion outperforms Condorcet and individual Rank Learning Methods"* (SIGIR 2009, $k=60$).
- **LSM-Tree Compaction**: O'Neil, Cheng, Gawlick & O'Neil, *"The Log-Structured Merge-Tree (LSM-tree)"* (*Acta Informatica*, 1996).
- **Galloping Set Intersection**: Demaine, López-Ortiz & Munro (SODA 2000); Baeza-Yates (CPM 2004).
- **Int8 Scalar Quantization & PostgreSQL GIN Baseline**: Apache Lucene / FAISS SQ8 quantization (4x vector memory reduction); PostgreSQL documentation on GIN index weight omission and `ts_rank()` heap tuple rechecks.

## Verification

```bash
# Full test suite (27 tests, 125 assertions)
./vendor/bin/phpunit

# Autonomous Tiered LSM-Tree Compaction verification
./vendor/bin/phpunit tests/Feature/AutonomousCompactionTest.php

# Transaction ACID rollback proof (SHA-256 equivalence)
./vendor/bin/phpunit tests/Feature/AcidRollbackTest.php

# 50-query exact recall verification vs PostgreSQL (requires compiled segments)
php scripts/verify_recall.php
```

## Demo & Testing

Pre-configured collections for [Hoppscotch](https://hoppscotch.io) and [Postman](https://www.postman.com):
- Native Hoppscotch: [`demo/hoppscotch/IMPORT_AS_HOPPSCOTCH.json`](demo/hoppscotch/IMPORT_AS_HOPPSCOTCH.json)
- Postman Collection: [`demo/hoppscotch/IMPORT_AS_POSTMAN.json`](demo/hoppscotch/IMPORT_AS_POSTMAN.json)
- OpenAPI 3.0 Spec: [`demo/hoppscotch/IMPORT_AS_OPENAPI.json`](demo/hoppscotch/IMPORT_AS_OPENAPI.json)

## Subdirectories & System Boundaries

- [art](art/README.md): Visual lockups, ink art banners, and benchmark chart assets.
- [src](src/README.md): Core package coordinator, service provider, and subsystems.
  - [src/Commands](src/Commands/README.md): Artisan management commands for indexing, compaction, and status.
  - [src/Contracts](src/Contracts/README.md): Interface definitions for tokenizers and embedding providers.
  - [src/Engine](src/Engine/README.md): Low-level search kernel (binary formats, BM25, WAND, vectors, storage).
  - [src/Facades](src/Facades/README.md): Static Laravel facade accessor.
  - [src/Http](src/Http/README.md): HTTP search controllers and API endpoints.
  - [src/Octane](src/Octane/README.md): Laravel Octane lifecycle event listeners.
  - [src/Scout](src/Scout/README.md): Laravel Scout engine driver and fluent query builder.
- [benchmarks](benchmarks/README.md): High-concurrency load testing harnesses (k6).
- [config](config/README.md): Default runtime package configuration.
- [demo](demo/README.md): Containerized verification runtime and side-by-side comparative HTTP servers.
- [scripts](scripts/README.md): Verification harnesses for the 4 hardest query challenges and 50-query recall tests.
- [tests](tests/README.md): Automated unit and feature test suites (ACID rollback proofs, autonomous compaction, multi-index isolation).

## Global Invariants

- Postings lists across all binary segments are strictly ordered ascending by docID to guarantee galloping exponential search correctness.
- Segments on disk are immutable once compiled; deletes mutate only atomic single-bit `.del` bitmasks.
- Database transactions defer filesystem writes and auto-compaction to `DB::afterCommit()`; aborted transactions maintain bit-for-bit SHA-256 equivalence with pre-transaction state.
- L0 delta segment compaction and tombstone purging execute strictly post-commit, maintaining consistent segment geometry without cron workers.

## Global Side Effects

- Writes and updates immutable `.seg` segment files, `manifest.json`, and `.del` tombstone bitmasks in the configured storage directory.
- Reads records from PostgreSQL during `strata:index` and writes synthetic product rows during `strata:seed`.

## License

MIT
