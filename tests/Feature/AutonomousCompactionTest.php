<?php

declare(strict_types=1);

namespace Strata\Tests\Feature;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Strata\Scout\StrataEngine;
use Strata\Strata;
use Strata\Tests\TestCase;

/**
 * Systems-Level Verification: Autonomous Tiered LSM-Tree Compaction State Machine
 *
 * Verifies that:
 * 1. L0 segment accumulation triggers autonomous L1 consolidation when exceeding threshold.
 * 2. Search retrieval recall and payload integrity remain 100% identical post-compaction.
 * 3. Deleted/tombstoned documents are physically purged and reclaimed during compaction.
 * 4. The strata:compact console command functions cleanly without reflection hacks.
 * 5. Compaction respects DB::transaction boundaries (ACID rollback safety).
 */
final class AutonomousCompactionTest extends TestCase
{
    private string $storageDir;
    private Strata $strata;
    private StrataEngine $engine;

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => '',
        ]);
        $app['config']->set('strata.auto_compact', true);
        $app['config']->set('strata.compaction_threshold', 4);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->storageDir = sys_get_temp_dir() . '/strata_compact_' . bin2hex(random_bytes(4));
        mkdir($this->storageDir, 0755, true);
        config(['strata.path' => $this->storageDir]);

        $this->strata = new Strata(['path' => $this->storageDir]);
        $this->app->instance(Strata::class, $this->strata);
        $this->engine = new StrataEngine($this->strata);
    }

    protected function tearDown(): void
    {
        $this->recursiveRmdir($this->storageDir);
        parent::tearDown();
    }

    public function testAutonomousCompactionTriggersWhenL0ExceedsThreshold(): void
    {
        $index = 'compaction_test';

        // Write 3 consecutive batches with distinct items (threshold is 4)
        $items = [
            1 => 'Titanium Laptop Stand',
            2 => 'Ergonomic Mechanical Keyboard',
            3 => 'Studio Condenser Microphone',
            4 => 'Curved Gaming Monitor',
        ];

        for ($b = 1; $b <= 3; $b++) {
            $model = $this->createMockItem($b, $items[$b], $index);
            $this->engine->update(new Collection([$model]));
        }

        $manifestBefore = $this->strata->getManifest($index);
        $this->assertCount(3, $manifestBefore->segments, 'Should have 3 L0 segments before reaching threshold');
        $this->assertEquals(3, $manifestBefore->totalDocs);

        // Record the 3 original segment file paths
        $originalPaths = array_map(fn($s) => $s['path'], $manifestBefore->segments);
        foreach ($originalPaths as $p) {
            $this->assertFileExists($p);
        }

        // Write 4th batch -> Threshold of 4 is reached, triggering autoCompact!
        $model4 = $this->createMockItem(4, $items[4], $index);
        $this->engine->update(new Collection([$model4]));

        $manifestAfter = $this->strata->getManifest($index);

        // Assert that the 4 L0 segments were consolidated into exactly 1 L1 segment
        $this->assertCount(1, $manifestAfter->segments, 'Auto-compaction should consolidate 4 L0 segments into 1 segment');
        $this->assertEquals(4, $manifestAfter->totalDocs, 'Total documents must be preserved');
        $this->assertEquals(1, $manifestAfter->segments[0]['level'], 'Target level should be Level 1');

        // Assert old segment files were safely unlinked from disk
        foreach ($originalPaths as $p) {
            $this->assertFileDoesNotExist($p, "Old segment {$p} should have been unlinked");
        }

        // Verify search retrieval works on the consolidated segment
        $allResults = $this->strata->search($index, 'Monitor');
        $this->assertCount(1, $allResults);
        $this->assertEquals(4, $allResults[0]['id']);

        // Verify fast-path search returns correct item attributes
        $singleResult = $this->strata->search($index, 'Keyboard');
        $this->assertNotEmpty($singleResult);
        $this->assertEquals(2, $singleResult[0]['id']);
        $this->assertEquals('Ergonomic Mechanical Keyboard', $singleResult[0]['title']);
    }

    public function testCompactionPurgesTombstonedDocuments(): void
    {
        $index = 'purge_test';

        // Index 2 models in segment 1
        $m1 = $this->createMockItem(101, 'Mechanical tactile keyboard', $index);
        $m2 = $this->createMockItem(102, 'Wireless laser mouse', $index);
        $this->engine->update(new Collection([$m1, $m2]));

        // Index 1 model in segment 2
        $m3 = $this->createMockItem(103, 'Noise cancelling wireless headphones', $index);
        $this->engine->update(new Collection([$m3]));

        // Delete m2 (mouse) -> marks tombstone in bitmask
        $this->engine->delete(new Collection([$m2]));

        // Search immediately excludes m2
        $searchBefore = $this->strata->search($index, 'mouse');
        $this->assertCount(0, $searchBefore, 'Tombstoned mouse must not appear in search results');

        // Execute explicit compaction
        $newSeg = $this->strata->compact($index, targetLevel: 2);
        $this->assertNotNull($newSeg);

        // Verify post-compaction: docCount is now 2 (101 and 103), 102 was physically purged
        $refreshedManifest = $this->strata->getManifest($index);
        $this->assertCount(1, $refreshedManifest->segments);
        $this->assertEquals(2, $refreshedManifest->totalDocs, 'Tombstoned document must be purged from total count');

        // Verify active documents remain fully searchable
        $this->assertCount(1, $this->strata->search($index, 'keyboard'));
        $this->assertCount(1, $this->strata->search($index, 'headphones'));
        $this->assertCount(0, $this->strata->search($index, 'mouse'));
    }

    public function testArtisanConsoleCompactCommand(): void
    {
        $index = 'artisan_compact';

        // Seed 3 segments
        for ($i = 1; $i <= 3; $i++) {
            $m = $this->createMockItem($i, "Document record {$i} for console testing", $index);
            $this->engine->update(new Collection([$m]));
        }

        $this->assertCount(3, $this->strata->getManifest($index)->segments);

        // Execute strata:compact console command
        $exitCode = Artisan::call('strata:compact', [
            'index' => $index,
            '--target-level' => 2,
        ]);

        $this->assertEquals(0, $exitCode);
        $this->assertCount(1, $this->strata->getManifest($index)->segments);
        $this->assertEquals(3, $this->strata->getManifest($index)->totalDocs);

        // Running command again when already compacted should be a graceful no-op
        $exitCodeSecond = Artisan::call('strata:compact', ['index' => $index]);
        $this->assertEquals(0, $exitCodeSecond);
    }

    public function testCompactionRespectsAcidTransactionRollback(): void
    {
        $index = 'acid_compact_test';

        // Seed initial document outside transaction
        $m0 = $this->createMockItem(1, 'Baseline permanent warehouse asset', $index);
        $this->engine->update(new Collection([$m0]));

        $manifestInitial = $this->strata->getManifest($index);
        $this->assertCount(1, $manifestInitial->segments);

        // Start database transaction and write 5 batches (would normally trigger auto-compaction)
        DB::beginTransaction();

        for ($b = 2; $b <= 6; $b++) {
            $m = $this->createMockItem($b, "Uncommitted pending draft {$b}", $index);
            $this->engine->update(new Collection([$m]));
        }

        // Abort transaction
        DB::rollBack();

        // Manifest and storage must remain untouched
        $manifestAfterRollback = $this->strata->getManifest($index);
        $this->assertCount(1, $manifestAfterRollback->segments, 'Rolled back batches must not trigger auto-compaction or create segments');
        $this->assertEquals(1, $manifestAfterRollback->totalDocs);

        // Only baseline document exists
        $this->assertCount(1, $this->strata->search($index, 'Baseline'));
        $this->assertCount(0, $this->strata->search($index, 'Uncommitted'));
    }

    private function createMockItem(int $id, string $title, string $index): Model
    {
        return new class($id, $title, $index) extends Model {
            public $id;
            public string $title;
            public string $indexName;

            public function __construct(int $id, string $title, string $index)
            {
                $this->id = $id;
                $this->title = $title;
                $this->indexName = $index;
            }

            public function searchableAs(): string
            {
                return $this->indexName;
            }

            public function getScoutKey(): int
            {
                return $this->id;
            }

            public function toSearchableArray(): array
            {
                return [
                    'id' => $this->id,
                    'title' => $this->title,
                    'status' => 'active',
                ];
            }
        };
    }

    private function recursiveRmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = scandir($dir);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->recursiveRmdir($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}
