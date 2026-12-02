<?php

declare(strict_types=1);

namespace Strata\Commands;

use Illuminate\Console\Command;
use Strata\Strata;

final class StrataCompactCommand extends Command
{
    protected $signature = 'strata:compact 
                            {index=default : Index name to compact}
                            {--target-level=2 : Target merge level for consolidated master segment}';

    protected $description = 'Consolidate fragmented segments into a single unified master segment for sub-millisecond retrieval';

    public function handle(Strata $strata): int
    {
        ini_set('memory_limit', '2048M');

        $index = (string)$this->argument('index');
        $targetLevel = (int)$this->option('target-level');

        $manifest = $strata->getManifest($index);
        $segmentCount = count($manifest->segments);

        if ($segmentCount === 0) {
            $this->info("No segments found in index [{$index}].");
            return self::SUCCESS;
        }

        $this->info("Compacting {$segmentCount} segment(s) ({$manifest->totalDocs} total documents) in index [{$index}]...");
        $startTime = microtime(true);

        $newSegPath = $strata->compact($index, $targetLevel);

        if ($newSegPath === null) {
            $this->info("No compaction required for index [{$index}].");
            return self::SUCCESS;
        }

        $duration = round(microtime(true) - $startTime, 2);
        $refreshedManifest = $strata->getManifest($index);
        $this->info("✓ Compaction completed: Consolidated into {$newSegPath} ({$refreshedManifest->totalDocs} documents) in {$duration}s.");

        return self::SUCCESS;
    }
}
