<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Strata\Facades\Strata;

class ProductSearchController extends Controller
{
    public function health(): JsonResponse
    {
        $manifest = Strata::getManifest('products');
        $dbHealthy = true;
        $dbError = null;

        try {
            DB::selectOne('SELECT 1 AS ok');
        } catch (\Throwable) {
            $dbHealthy = false;
            $dbError = 'Database unavailable';
        }

        return response()->json([
            'status' => $dbHealthy ? 'healthy' : 'degraded',
            'project' => 'laravel-with-strata',
            'laravel_version' => app()->version(),
            'engine' => 'ayewar/strata (In-Process Block-Max WAND)',
            'database' => config('database.default') . ':' . config('database.connections.' . config('database.default') . '.database'),
            'database_healthy' => $dbHealthy,
            'database_error' => $dbError,
            'indexed_docs' => $manifest->totalDocs,
            'segments' => count($manifest->segments),
        ], $dbHealthy ? 200 : 503);
    }

    /**
     * Search indexed product catalog using Strata::index() with Block-Max WAND pruning.
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:500'],
            'index' => ['nullable', 'string', 'alpha_dash', 'max:64'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'offset' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'status' => ['nullable', 'string', 'max:64'],
            'in_stock' => ['nullable', 'in:true,false,1,0'],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));
        $index = (string) ($validated['index'] ?? 'products');
        $limit = (int) ($validated['limit'] ?? 10);
        $offset = (int) ($validated['offset'] ?? 0);
        $status = $validated['status'] ?? null;
        $inStock = $validated['in_stock'] ?? null;

        $filters = [];
        if ($status !== null && $status !== '') {
            $filters['status'] = (string) $status;
        }
        if ($inStock !== null && $inStock !== '') {
            $filters['in_stock'] = filter_var($inStock, FILTER_VALIDATE_BOOLEAN);
        }

        $t0 = hrtime(true);

        $results = Strata::index($index)
            ->query($query)
            ->filter($filters)
            ->limit($limit)
            ->offset($offset)
            ->fast()
            ->get();

        $latencyMs = round((hrtime(true) - $t0) / 1_000_000.0, 3);

        return response()->json([
            'data' => $results->values(),
            'meta' => [
                'project' => 'laravel-with-strata',
                'engine' => "Strata::index(\"{$index}\") [Block-Max WAND]",
                'query' => $query,
                'filters' => $filters,
                'limit' => $limit,
                'offset' => $offset,
                'count' => $results->count(),
                'ranked' => $query !== '',
                'latency_ms' => $latencyMs,
            ],
        ])->header('X-Search-Engine', 'ayewar-strata')
          ->header('X-Execution-Time-Ms', "{$latencyMs}ms");
    }

    public function show(int $id): JsonResponse
    {
        $t0 = hrtime(true);

        try {
            $product = Product::findOrFail($id);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => 'Product not found',
                'project' => 'laravel-with-strata',
            ], 404);
        } catch (\Throwable) {
            return response()->json([
                'error' => 'Database unavailable',
                'project' => 'laravel-with-strata',
            ], 503);
        }

        $latencyMs = round((hrtime(true) - $t0) / 1_000_000.0, 3);

        return response()->json([
            'data' => $product,
            'meta' => [
                'project' => 'laravel-with-strata',
                'source' => 'PostgreSQL Eloquent (strata_bench_products)',
                'latency_ms' => $latencyMs,
            ],
        ]);
    }
}
