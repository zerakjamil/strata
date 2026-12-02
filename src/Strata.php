<?php

declare(strict_types=1);

namespace Strata;

use Strata\Engine\Binary\Manifest;
use Strata\Engine\Binary\SegmentReader;
use Strata\Engine\Binary\SegmentWriter;
use Strata\Engine\Fusion\ReciprocalRankFusion;
use Strata\Scout\StrataBuilder;

final class Strata
{
    private string $storagePath;
    private int $vectorDimension;
    private int $rrfK;
    private int $defaultCompactionThreshold;
    /** @var array<string, Manifest> */
    private array $manifests = [];
    /** @var array<string, string> */
    private array $manifestMtimes = [];
    /** @var array<string, SegmentReader> */
    private array $readers = [];
    /** @var array<string, array{fp: resource, depth: int}> */
    private array $indexLocks = [];

    public function __construct(array $config = [])
    {
        $this->storagePath = $config['path'] ?? (getcwd() . '/storage/strata');
        $this->vectorDimension = max(0, (int) ($config['vector_dimension'] ?? 384));
        $this->rrfK = max(1, (int) ($config['rrf_k'] ?? 60));
        $this->defaultCompactionThreshold = max(1, (int) ($config['compaction_threshold'] ?? 4));
    }

    /**
     * Execute a mutating callback under an index-level exclusive lock (reentrant per process).
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function withIndexLock(string $index, callable $callback): mixed
    {
        $storageDir = $this->getStoragePath($index);
        if (isset($this->indexLocks[$storageDir])) {
            $this->indexLocks[$storageDir]['depth']++;
            try {
                return $callback();
            } finally {
                $this->indexLocks[$storageDir]['depth']--;
            }
        }

        $lockPath = sys_get_temp_dir() . '/strata_index_' . sha1($storageDir) . '.lock';
        $fp = @fopen($lockPath, 'c+');
        if ($fp === false) {
            throw new \RuntimeException("Failed to acquire index lock: {$lockPath}");
        }

        flock($fp, LOCK_EX);
        $this->indexLocks[$storageDir] = ['fp' => $fp, 'depth' => 1];

        try {
            return $callback();
        } finally {
            if (isset($this->indexLocks[$storageDir])) {
                $this->indexLocks[$storageDir]['depth']--;
                if ($this->indexLocks[$storageDir]['depth'] <= 0) {
                    $handle = $this->indexLocks[$storageDir]['fp'];
                    unset($this->indexLocks[$storageDir]);
                    flock($handle, LOCK_UN);
                    fclose($handle);
                }
            }
        }
    }

    public function index(string $indexName): StrataBuilder
    {
        return new StrataBuilder($this, $indexName);
    }

    /**
     * Search active segments using upper-bound pruning and optional hybrid vector fusion.
     *
     * @param array<string, scalar> $filters
     * @return array<int, array<string, mixed>>
     */
    public function search(
        string $index,
        string $query = '',
        ?string $queryVector = null,
        array $filters = [],
        int $limit = 20,
        int $offset = 0,
        bool $fastPath = true
    ): array {
        $manifest = $this->getManifest($index);
        $results = [];
        $theta = 0.0;
        $topScoresHeap = [];
        $neededCount = $limit + $offset;

        foreach ($manifest->segments as $segMeta) {
            $path = $segMeta['path'];
            if (!isset($this->readers[$path])) {
                if (!file_exists($path)) {
                    continue;
                }
                $this->readers[$path] = new SegmentReader(
                    $path,
                    null,
                    null,
                    new ReciprocalRankFusion($this->rrfK)
                );
            }

            $segResults = $this->readers[$path]->search(
                query: $query,
                queryVector: $queryVector,
                filters: $filters,
                limit: $limit,
                offset: $offset,
                fastPath: $fastPath,
                sharedTheta: $theta
            );

            foreach ($segResults as $r) {
                $results[] = $r;
                $score = (float)($r['_score'] ?? 0.0);
                $topScoresHeap[] = $score;
                if ($neededCount > 0 && count($topScoresHeap) >= $neededCount) {
                    sort($topScoresHeap);
                    if (count($topScoresHeap) > $neededCount) {
                        array_shift($topScoresHeap);
                    }
                    $theta = max($theta, $topScoresHeap[0]);
                }
            }

            // shortcut: heuristic lexical cross-segment cutoff when top-K satisfies full-term floor; skipped for hybrid/vector queries
            if ($fastPath && $queryVector === null && $neededCount > 0 && count($topScoresHeap) >= $neededCount && $theta > 0.0) {
                $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(trim($query)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $minFullMatchScore = count($tokens) >= 2 ? (count($tokens) * 1.8) : 1.5;
                if ($theta >= $minFullMatchScore) {
                    break;
                }
            }
        }

        usort($results, fn($a, $b) => ($b['_score'] ?? 0.0) <=> ($a['_score'] ?? 0.0));

        if ($offset > 0 || ($limit > 0 && count($results) > $limit)) {
            return array_slice($results, $offset, $limit > 0 ? $limit : null);
        }

        return $results;
    }

    /**
     * Tombstone documents by external model keys across all segments in an index.
     *
     * @param array<int|string> $keys
     * @param string $index
     * @return int Total documents marked deleted
     */
    public function deleteKeys(array $keys, string $index = 'default'): int
    {
        $deletedTotal = 0;
        $manifest = $this->getManifest($index);

        foreach ($manifest->segments as $segMeta) {
            $path = $segMeta['path'];
            if (!file_exists($path)) {
                continue;
            }

            if (!isset($this->readers[$path])) {
                $this->readers[$path] = SegmentReader::open($path);
            }

            $reader = $this->readers[$path];

            foreach ($keys as $key) {
                $internalDocId = $reader->findDocIndexByKey($key);
                if ($internalDocId !== null && !$reader->isDeleted($internalDocId)) {
                    $reader->markDeletedByDocId($internalDocId);
                    $deletedTotal++;
                }
            }
        }

        return $deletedTotal;
    }

    /**
     * Consolidate fragmented segments into a single unified master segment.
     * Purges tombstoned (deleted) records, unlinks obsolete .seg and .del files,
     * evicts old cached readers, and atomically commits the updated manifest.
     *
     * @param string $index Index name
     * @param int $targetLevel Target LSM-Tree level (1 = consolidated L1, 2 = master L2)
     * @param array<string>|null $segmentPaths Optional subset of segment paths to compact
     * @return string|null Path to the newly created consolidated segment, or null if no compaction performed
     */
    public function compact(string $index = 'default', int $targetLevel = 1, ?array $segmentPaths = null): ?string
    {
        return $this->withIndexLock($index, function () use ($index, $targetLevel, $segmentPaths): ?string {
            $manifest = $this->getManifest($index, forceReload: true);
            $storageDir = $this->getStoragePath($index);

            $targetSegments = [];
            foreach ($manifest->segments as $segMeta) {
                $p = $segMeta['path'];
                if ($segmentPaths === null || in_array($p, $segmentPaths, true)) {
                    if (file_exists($p)) {
                        $targetSegments[] = $segMeta;
                    }
                }
            }

            if (count($targetSegments) <= 1 && $segmentPaths === null) {
                if (count($targetSegments) === 1) {
                    $segPath = $targetSegments[0]['path'];
                    $delPath = substr($segPath, 0, -4) . '.del';
                    if (!file_exists($delPath) || filesize($delPath) === 0) {
                        return null;
                    }
                } else {
                    return null;
                }
            }

            if (empty($targetSegments)) {
                return null;
            }

            $openReaders = [];
            $vectorDimension = $this->vectorDimension;
            foreach ($targetSegments as $segMeta) {
                $p = $segMeta['path'];
                if (!isset($this->readers[$p])) {
                    $this->readers[$p] = new SegmentReader(
                        $p,
                        null,
                        null,
                        new ReciprocalRankFusion($this->rrfK)
                    );
                }
                $openReaders[$p] = $this->readers[$p];
                $vectorDimension = $this->readers[$p]->getHeader()->vectorDimension;
            }

            // Process newest segments first so newer live or deleted versions shadow older copies
            $consolidatedDocs = [];
            $seenKeys = [];
            $reversedSegments = array_reverse($targetSegments);
            $multiSegment = count($targetSegments) > 1;

            foreach ($reversedSegments as $segMeta) {
                $path = $segMeta['path'];
                $reader = $openReaders[$path];
                $docCount = $reader->getHeader()->docCount;

                for ($d = 0; $d < $docCount; $d++) {
                    if ($reader->isDeleted($d)) {
                        if ($multiSegment) {
                            $deletedPayload = $reader->readDocStoreRecord($d);
                            if (isset($deletedPayload['id'])) {
                                $seenKeys[$deletedPayload['id']] = true;
                            }
                        }
                        continue;
                    }

                    $payload = $reader->readDocStoreRecord($d);
                    if ($payload === null) {
                        continue;
                    }

                    $docKey = $payload['id'] ?? null;
                    if ($docKey !== null && isset($seenKeys[$docKey])) {
                        continue;
                    }
                    if ($docKey !== null) {
                        $seenKeys[$docKey] = true;
                    }

                    $text = $payload['_text'] ?? null;
                    if ($text === null) {
                        $textParts = [];
                        foreach ($payload as $k => $val) {
                            if ($k !== 'id' && !str_starts_with($k, '_') && is_string($val)) {
                                $textParts[] = $val;
                            }
                        }
                        $text = implode(' ', $textParts);
                    }

                    $filters = $payload['_filters'] ?? null;
                    if ($filters === null) {
                        $filters = [];
                        foreach ($payload as $k => $val) {
                            if ($k !== 'id' && !str_starts_with($k, '_') && (is_scalar($val) || is_null($val))) {
                                if (is_bool($val) || is_numeric($val) || (is_string($val) && strlen($val) < 64)) {
                                    $filters[$k] = $val;
                                }
                            }
                        }
                    }

                    $quantizedVec = $reader->readQuantizedVector($d);

                    $consolidatedDocs[] = [
                        'id' => $docKey ?? count($consolidatedDocs),
                        'text' => $text,
                        'filters' => $filters,
                        'quantized_vector' => $quantizedVec,
                        'payload' => $payload,
                    ];
                }
            }

            usort($consolidatedDocs, fn($a, $b) => ($a['id'] <=> $b['id']));

            if (!is_dir($storageDir)) {
                mkdir($storageDir, 0755, true);
            }

            // Write new segment and commit manifest BEFORE deleting source files so crash/OOM never loses data
            $newSegPath = null;
            $newDocCount = 0;

            if (!empty($consolidatedDocs)) {
                $prefix = ($targetLevel >= 2) ? 'seg_master_' : 'seg_l1_';
                $newSegPath = $storageDir . '/' . $prefix . time() . '_' . bin2hex(random_bytes(3)) . '.seg';

                $writer = new SegmentWriter();
                $newHeader = $writer->write($newSegPath, $consolidatedDocs, $vectorDimension);
                $newDocCount = $newHeader->docCount;
            }

            $targetPaths = array_map(fn($s) => $s['path'], $targetSegments);
            $newManifest = new Manifest(generation: $manifest->generation);

            foreach ($manifest->segments as $segMeta) {
                if (!in_array($segMeta['path'], $targetPaths, true) && file_exists($segMeta['path'])) {
                    $newManifest->addSegment(
                        $segMeta['path'],
                        $segMeta['doc_count'] ?? $segMeta['docCount'] ?? 0,
                        $segMeta['level'] ?? 0
                    );
                }
            }

            if ($newSegPath !== null) {
                $newManifest->addSegment($newSegPath, $newDocCount, level: $targetLevel);
            }

            $manifestFile = $storageDir . '/manifest.json';
            $newManifest->save($manifestFile);

            clearstatcache(true, $manifestFile);
            $stat = @stat($manifestFile);
            $this->manifests[$index] = $newManifest;
            $this->manifestMtimes[$index] = $stat ? ($stat['mtime'] . '_' . $stat['size'] . '_' . $stat['ino']) : '';

            // Safe cleanup only after new segment + manifest are durable on disk
            foreach ($targetSegments as $segMeta) {
                $p = $segMeta['path'];
                if (isset($this->readers[$p])) {
                    $this->readers[$p]->close();
                    unset($this->readers[$p]);
                }
                if (file_exists($p)) {
                    @unlink($p);
                }
                $delFile = substr($p, 0, -4) . '.del';
                if (file_exists($delFile)) {
                    @unlink($delFile);
                }
            }

            return $newSegPath;
        });
    }

    /**
     * Autonomous LSM-Tree Compaction.
     * Checks if the number of L0 segments exceeds the compaction threshold.
     * If exceeded, merges all L0 segments into an L1 consolidated segment.
     * If L1 segment count also exceeds threshold, promotes to an L2 master segment.
     *
     * @param string $index Index name
     * @param int $threshold Threshold of segments before triggering compaction (default: 4)
     * @return bool True if compaction was performed, false otherwise
     */
    public function autoCompact(string $index = 'default', ?int $threshold = null): bool
    {
        $threshold = max(1, $threshold ?? $this->defaultCompactionThreshold);
        return $this->withIndexLock($index, function () use ($index, $threshold): bool {
            $manifest = $this->getManifest($index, forceReload: true);
            $l0Segments = [];
            $l1Segments = [];

            foreach ($manifest->segments as $segMeta) {
                $lvl = $segMeta['level'] ?? 0;
                if ($lvl === 0) {
                    $l0Segments[] = $segMeta['path'];
                } elseif ($lvl === 1) {
                    $l1Segments[] = $segMeta['path'];
                }
            }

            if (count($l0Segments) >= $threshold) {
                $this->compact($index, targetLevel: 1, segmentPaths: $l0Segments);

                $refreshedManifest = $this->getManifest($index, forceReload: true);
                $newL1 = array_filter($refreshedManifest->segments, fn($s) => ($s['level'] ?? 0) === 1);
                if (count($newL1) >= $threshold) {
                    $this->compact($index, targetLevel: 2);
                }

                return true;
            }

            if (count($manifest->segments) >= ($threshold * 2)) {
                $this->compact($index, targetLevel: 2);
                return true;
            }

            return false;
        });
    }

    public function getManifest(string $index = 'default', bool $forceReload = false): Manifest
    {
        $indexPath = $this->getStoragePath($index);
        $manifestFile = $indexPath . '/manifest.json';

        if (!file_exists($manifestFile) && in_array($index, ['default', 'products'], true)) {
            $manifestFile = $this->storagePath . '/manifest.json';
        }

        clearstatcache(true, $manifestFile);
        $stat = @stat($manifestFile);
        $cacheKey = $stat ? ($stat['mtime'] . '_' . $stat['size'] . '_' . $stat['ino']) : '';

        if ($forceReload || !isset($this->manifests[$index]) || ($this->manifestMtimes[$index] ?? '') !== $cacheKey) {
            if ($stat !== false) {
                $this->manifests[$index] = Manifest::load($manifestFile);
                $this->manifestMtimes[$index] = $cacheKey;
            } else {
                $this->manifests[$index] = new Manifest();
                $this->manifestMtimes[$index] = '';
            }
        }

        return $this->manifests[$index];
    }

    public function deleteIndex(string $index): void
    {
        $this->withIndexLock($index, function () use ($index): void {
            $path = $this->getStoragePath($index);
            $dirPrefix = rtrim($path, '/') . '/';

            foreach ($this->readers as $segPath => $reader) {
                if (str_starts_with($segPath, $dirPrefix)) {
                    $reader->close();
                    unset($this->readers[$segPath]);
                }
            }

            if (is_dir($path)) {
                $files = glob($path . '/*');
                if ($files) {
                    foreach ($files as $f) {
                        if (is_file($f)) {
                            @unlink($f);
                        }
                    }
                }
                @rmdir($path);
            }

            unset($this->manifests[$index], $this->manifestMtimes[$index]);
        });
    }

    public function getStoragePath(string $index = ''): string
    {
        if ($index === '' || $index === 'default') {
            return $this->storagePath;
        }

        return $this->storagePath . '/' . $index;
    }
}
