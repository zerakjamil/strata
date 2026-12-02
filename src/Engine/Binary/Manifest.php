<?php

declare(strict_types=1);

namespace Strata\Engine\Binary;

final class Manifest
{
    /**
     * @param array<int, array{
     *     path: string,
     *     doc_count: int,
     *     level: int,
     *     created_at: int
     * }> $segments
     * @param int $totalDocs
     * @param int $generation
     */
    public function __construct(
        public array $segments = [],
        public int $totalDocs = 0,
        public int $generation = 1
    ) {}

    /**
     * Load manifest from storage path.
     */
    public static function load(string $manifestPath): self
    {
        if (!file_exists($manifestPath)) {
            return new self();
        }

        $raw = @file_get_contents($manifestPath);
        if ($raw === false) {
            throw new \RuntimeException("Failed to read manifest file: {$manifestPath}");
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new \RuntimeException("Corrupted manifest JSON: {$manifestPath}");
        }

        $dir = dirname($manifestPath);
        $segments = $data['segments'] ?? [];

        // Prefer segment files co-located beside manifest.json so clones/containers stay portable
        foreach ($segments as &$seg) {
            if (!empty($seg['path'])) {
                $localCandidate = $dir . '/' . basename($seg['path']);
                if (file_exists($localCandidate)) {
                    $seg['path'] = $localCandidate;
                }
            }
        }
        unset($seg);

        return new self(
            segments: $segments,
            totalDocs: (int)($data['total_docs'] ?? 0),
            generation: (int)($data['generation'] ?? 1)
        );
    }

    /**
     * Save manifest atomically to path under an advisory file lock.
     */
    public function save(string $manifestPath): void
    {
        $this->generation++;
        $dir = dirname($manifestPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $json = json_encode([
            'version' => 1,
            'generation' => $this->generation,
            'total_docs' => $this->totalDocs,
            'segments' => $this->segments,
            'updated_at' => time(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            throw new \RuntimeException("Failed to encode manifest JSON: {$manifestPath}");
        }

        $lockPath = sys_get_temp_dir() . '/strata_manifest_' . sha1($manifestPath) . '.lock';
        $lockFp = @fopen($lockPath, 'c+');
        if ($lockFp !== false) {
            flock($lockFp, LOCK_EX);
        }

        try {
            $temp = $manifestPath . '.tmp.' . bin2hex(random_bytes(4));
            if (@file_put_contents($temp, $json) === false) {
                @unlink($temp);
                throw new \RuntimeException("Failed to write temporary manifest: {$temp}");
            }
            if (!@rename($temp, $manifestPath)) {
                @unlink($temp);
                throw new \RuntimeException("Failed to atomically replace manifest: {$manifestPath}");
            }
        } finally {
            if ($lockFp !== false) {
                flock($lockFp, LOCK_UN);
                fclose($lockFp);
            }
        }
    }

    /**
     * Register a new segment file in the manifest.
     */
    public function addSegment(string $segmentPath, int $docCount, int $level = 0): void
    {
        $this->segments[] = [
            'path' => $segmentPath,
            'doc_count' => $docCount,
            'level' => $level,
            'created_at' => time(),
        ];
        $this->totalDocs += $docCount;
    }
}
