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
        $query = trim((string) $request->query('q', ''));
        $limit = max(1, min(100, (int) $request->query('limit', 10)));
        $offset = max(0, (int) $request->query('offset', 0));
        $status = $request->query('status');
        $inStock = $request->query('in_stock');

        $filters = [];
        if ($status !== null && $status !== '') {
            $filters['status'] = (string) $status;
        }
        if ($inStock !== null && $inStock !== '') {
            $filters['in_stock'] = filter_var($inStock, FILTER_VALIDATE_BOOLEAN);
        }

        $t0 = hrtime(true);

        $results = Strata::index('products')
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
                'engine' => 'Strata::index("products") [Block-Max WAND]',
                'query' => $query,
                'filters' => $filters,
                'limit' => $limit,
                'offset' => $offset,
                'count' => $results->count(),
                'ranked' => true,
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
