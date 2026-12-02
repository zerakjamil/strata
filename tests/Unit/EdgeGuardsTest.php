<?php

declare(strict_types=1);

namespace Strata\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Strata\Engine\Binary\SegmentWriter;
use Strata\Engine\Fusion\ReciprocalRankFusion;
use Strata\Engine\Lexical\SimpleTokenizer;
use Strata\Strata;

final class EdgeGuardsTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/strata_guards_' . bin2hex(random_bytes(4));
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    public function testSimpleTokenizerUsesMultibyteCharLength(): void
    {
        $tokenizer = new SimpleTokenizer();
        $tokens = $tokenizer->tokenize('é öl keyboard');

        $this->assertNotContains('é', $tokens);
        $this->assertContains('öl', $tokens);
        $this->assertContains('keyboard', $tokens);
    }

    public function testReciprocalRankFusionRejectsNonPositiveK(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ReciprocalRankFusion(0);
    }

    public function testDeleteIndexPreservesSiblingPrefixIndex(): void
    {
        $strata = new Strata(['path' => $this->tempDir]);
        $this->appendSegment($strata, 'prod', [['id' => 1, 'text' => 'alpha mouse', 'payload' => ['id' => 1]]]);
        $this->appendSegment($strata, 'products', [['id' => 2, 'text' => 'alpha keyboard', 'payload' => ['id' => 2]]]);

        $this->assertNotEmpty($strata->search('prod', 'alpha'));
        $this->assertNotEmpty($strata->search('products', 'alpha'));

        $strata->deleteIndex('prod');

        $this->assertDirectoryDoesNotExist($this->tempDir . '/prod');
        $this->assertDirectoryExists($this->tempDir . '/products');
        $results = $strata->search('products', 'alpha');
        $this->assertCount(1, $results);
        $this->assertSame(2, $results[0]['id']);
    }

    public function testCompactDoesNotResurrectTombstonedKeyFromOlderSegment(): void
    {
        $strata = new Strata(['path' => $this->tempDir]);
        $this->appendSegment($strata, 'items', [
            ['id' => 10, 'text' => 'mechanical keyboard old', 'payload' => ['id' => 10]],
            ['id' => 11, 'text' => 'ergonomic mouse keep', 'payload' => ['id' => 11]],
        ]);
        $this->appendSegment($strata, 'items', [
            ['id' => 12, 'text' => 'standing desk new', 'payload' => ['id' => 12]],
        ]);
        $strata->deleteKeys([10], 'items');

        $this->assertEmpty($strata->search('items', 'keyboard'));

        $strata->compact('items');

        $this->assertEmpty($strata->search('items', 'keyboard'));
        $kept = $strata->search('items', 'mouse');
        $this->assertCount(1, $kept);
        $this->assertSame(11, $kept[0]['id']);
    }

    /**
     * @param array<int, array<string, mixed>> $docs
     */
    private function appendSegment(Strata $strata, string $index, array $docs): void
    {
        $dir = $strata->getStoragePath($index);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $segPath = $dir . '/seg_' . bin2hex(random_bytes(4)) . '.seg';
        (new SegmentWriter())->write($segPath, $docs);
        $manifest = $strata->getManifest($index, forceReload: true);
        $manifest->addSegment($segPath, count($docs), level: 0);
        $manifest->save($dir . '/manifest.json');
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = array_diff(scandir($dir) ?: [], ['.', '..']);
        foreach ($items as $item) {
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }
}
