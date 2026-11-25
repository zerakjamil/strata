<?php

declare(strict_types=1);

namespace Strata\Scripts;

require_once __DIR__ . '/../vendor/autoload.php';

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Strata\Scout\StrataEngine;
use Strata\Strata;

echo "======================================================================\n";
echo "       STRATA LIVE END-TO-END VERIFICATION & INTEGRATION SUITE        \n";
echo "======================================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertCondition(bool $condition, string $description): void
{
    global $passCount, $failCount;
    if ($condition) {
        echo "  [PASS] {$description}\n";
        $passCount++;
    } else {
        echo "  [FAIL] {$description}\n";
        $failCount++;
    }
}

// -------------------------------------------------------------------------
// STAGE 1: Live 2,000,000-Document Index Search & Block-Max WAND Pruning
// -------------------------------------------------------------------------
echo "[STAGE 1] Testing Live Search Kernel on 2,000,000 Documents (20 Segments)...\n";
$storageDir = realpath(__DIR__ . '/../storage/strata');
if (!$storageDir || !is_dir($storageDir)) {
    $storageDir = __DIR__ . '/../vendor/orchestra/testbench-core/laravel/storage/strata';
}

$strata = new Strata(['path' => $storageDir]);
$manifest = $strata->getManifest();

assertCondition($manifest->totalDocs === 2000000, "Manifest contains exactly 2,000,000 records (Actual: " . number_format($manifest->totalDocs) . ")");
assertCondition(count($manifest->segments) === 20, "Index is partitioned across 20 immutable binary segments");

$testQueries = [
    'mechanical keyboard',
    'wireless mouse',
    'ergonomic chair',
    'gaming monitor',
];

foreach ($testQueries as $q) {
    $t0 = hrtime(true);
    $results = $strata->search(
        index: 'default',
        query: $q,
        limit: 10,
        fastPath: true
    );
    $t1 = hrtime(true);
    $ms = round(($t1 - $t0) / 1e6, 2);

    assertCondition(count($results) > 0, "Query '{$q}' returned " . count($results) . " results in {$ms}ms (Top score: " . ($results[0]['_score'] ?? 'N/A') . ")");
    assertCondition($ms < 50.0, "Query latency for '{$q}' is sub-50ms ({$ms}ms)");
}

// -------------------------------------------------------------------------
// STAGE 2: Live Hybrid Vector Search & Reciprocal Rank Fusion
// -------------------------------------------------------------------------
echo "\n[STAGE 2] Testing Hybrid Vector Search & Reciprocal Rank Fusion...\n";

// Synthesize a 384-dimensional dense float vector
$testVector = [];
for ($i = 0; $i < 384; $i++) {
    $testVector[] = sin($i * 0.1);
}

$t0 = hrtime(true);
$hybridResults = $strata->index('default')
    ->query('mechanical keyboard')
    ->withVector($testVector)
    ->limit(5)
    ->fast()
    ->get();
$t1 = hrtime(true);
$hybridMs = round(($t1 - $t0) / 1e6, 2);

assertCondition(!empty($hybridResults), "Hybrid search returned " . count($hybridResults) . " blended results in {$hybridMs}ms");
assertCondition(isset($hybridResults[0]['id']), "Top hybrid result contains valid ID: " . ($hybridResults[0]['id'] ?? 'none'));

// -------------------------------------------------------------------------
// STAGE 3: Autonomous Tiered LSM-Tree Compaction Lifecycle
// -------------------------------------------------------------------------
echo "\n[STAGE 3] Testing Autonomous LSM-Tree Compaction (L0 -> L1 Consolidated)...\n";
$tempIndexDir = sys_get_temp_dir() . '/strata_live_lsm_' . bin2hex(random_bytes(4));
mkdir($tempIndexDir, 0755, true);

$liveStrata = new Strata(['path' => $tempIndexDir]);
$engine = new StrataEngine($liveStrata);
$testIndex = 'live_products';

$products = [
    1 => 'Enterprise Blade Rack Server',
    2 => 'Core Managed Ethernet Switch',
    3 => 'Fiber Optical Telecom Router',
    4 => 'Redundant Power Distribution Unit',
];

$models = [];
for ($b = 1; $b <= 3; $b++) {
    $models[$b] = new class($b, $products[$b], $testIndex) extends Model {
        public $id;
        public string $title;
        public string $idx;
        public function __construct(int $id, string $title, string $idx) {
            $this->id = $id;
            $this->title = $title;
            $this->idx = $idx;
        }
        public function searchableAs(): string { return $this->idx; }
        public function getScoutKey(): int { return $this->id; }
        public function toSearchableArray(): array { return ['id' => $this->id, 'title' => $this->title, 'status' => 'active']; }
    };
    $engine->update(new Collection([$models[$b]]));
}

$manifestPre = $liveStrata->getManifest($testIndex);
assertCondition(count($manifestPre->segments) === 3, "Pre-compaction: Index has exactly 3 L0 segments");

// Write 4th batch -> Auto-compaction triggers automatically!
$models[4] = new class(4, $products[4], $testIndex) extends Model {
    public $id;
    public string $title;
    public string $idx;
    public function __construct(int $id, string $title, string $idx) {
        $this->id = $id;
        $this->title = $title;
        $this->idx = $idx;
    }
    public function searchableAs(): string { return $this->idx; }
    public function getScoutKey(): int { return $this->id; }
    public function toSearchableArray(): array { return ['id' => $this->id, 'title' => $this->title, 'status' => 'active']; }
};
$engine->update(new Collection([$models[4]]));

$manifestPost = $liveStrata->getManifest($testIndex);
assertCondition(count($manifestPost->segments) === 1, "Post-compaction: 4 L0 segments autonomously merged into exactly 1 L1 segment");
assertCondition($manifestPost->segments[0]['level'] === 1, "Consolidated segment level is Level 1 (L1)");
assertCondition($manifestPost->totalDocs === 4, "Total document count is preserved post-compaction (4 docs)");

// Verify search integrity post-compaction
$retrievedServer = $liveStrata->search($testIndex, 'Server');
assertCondition(count($retrievedServer) === 1 && $retrievedServer[0]['id'] === 1, "Post-compaction search retrieved Server (ID: 1)");

$retrievedRouter = $liveStrata->search($testIndex, 'Router');
assertCondition(count($retrievedRouter) === 1 && $retrievedRouter[0]['id'] === 3, "Post-compaction search retrieved Router (ID: 3)");

// -------------------------------------------------------------------------
// STAGE 4: Atomic Tombstone Deletion & Physical Compaction Purge
// -------------------------------------------------------------------------
echo "\n[STAGE 4] Testing Tombstone Bitmask Deletion and Physical Purge...\n";

// Delete item 3 (Fiber Optical Telecom Router)
$engine->delete(new Collection([$models[3]]));
$searchAfterDelete = $liveStrata->search($testIndex, 'Router');
assertCondition(count($searchAfterDelete) === 0, "Deleted Router (ID: 3) is immediately excluded from search results via bitmask");

// Run manual compact to purge tombstones physically
$masterSeg = $liveStrata->compact($testIndex, targetLevel: 2);
assertCondition($masterSeg !== null && file_exists($masterSeg), "Compaction produced physical master segment");

$manifestPurged = $liveStrata->getManifest($testIndex);
assertCondition($manifestPurged->totalDocs === 3, "Tombstone was physically purged; total docs decreased to 3");
assertCondition($manifestPurged->segments[0]['level'] === 2, "Promoted to Level 2 (L2 Master Segment)");

// Confirm remaining documents are intact
$searchRemaining = $liveStrata->search($testIndex, 'Ethernet');
assertCondition(count($searchRemaining) === 1 && $searchRemaining[0]['id'] === 2, "Remaining Ethernet Switch (ID: 2) is active and searchable");

// -------------------------------------------------------------------------
// STAGE 5: Cleanup & Final Results
// -------------------------------------------------------------------------
echo "\n[STAGE 5] Cleaning up temporary test artifacts...\n";
$liveStrata->deleteIndex($testIndex);
if (is_dir($tempIndexDir)) {
    @rmdir($tempIndexDir);
}
assertCondition(!is_dir($tempIndexDir), "Temporary live test directory cleanly deleted");

echo "\n======================================================================\n";
echo sprintf("LIVE TEST COMPLETED: %d PASSED, %d FAILED\n", $passCount, $failCount);
echo "======================================================================\n";

exit($failCount > 0 ? 1 : 0);
