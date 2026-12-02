<?php

declare(strict_types=1);

namespace Strata\Facades;

use Illuminate\Support\Facades\Facade;
use Strata\Scout\StrataBuilder;

/**
 * @method static StrataBuilder index(string $indexName)
 * @method static array search(string $index, string $query = '', ?string $queryVector = null, array $filters = [], int $limit = 20, int $offset = 0, bool $fastPath = true)
 * @method static int deleteKeys(array $keys, string $index = 'default')
 * @method static ?string compact(string $index = 'default', int $targetLevel = 1, ?array $segmentPaths = null)
 * @method static bool autoCompact(string $index = 'default', ?int $threshold = null)
 * @method static \Strata\Engine\Binary\Manifest getManifest(string $index = 'default', bool $forceReload = false)
 * @method static void deleteIndex(string $index)
 * @method static string getStoragePath(string $index = '')
 *
 * @see \Strata\Strata
 */
final class Strata extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Strata\Strata::class;
    }
}
