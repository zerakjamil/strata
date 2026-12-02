<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductSearchController extends Controller
{
    public function health(): JsonResponse
    {
        try {
            DB::selectOne('SELECT 1 AS ok');
        } catch (\Throwable) {
            return response()->json([
                'status' => 'unhealthy',
                'project' => 'laravel-without-strata',
                'error' => 'Database unavailable',
            ], 503);
        }

        return response()->json([
            'status' => 'healthy',
            'project' => 'laravel-without-strata',
            'laravel_version' => app()->version(),
            'engine' => 'Regular Eloquent SQL Search (ILIKE / PostgreSQL FTS)',
            'database' => config('database.default') . ':' . config('database.connections.' . config('database.default') . '.database'),
        ]);
    }

    /**
     * Regular Laravel Eloquent SQL search (ILIKE per search term, unranked).
     */
    public function search(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        $builder = Product::query()->select(['id', 'title', 'slug', 'sku', 'price', 'status', 'in_stock']);

        if ($query !== '') {
            foreach (preg_split('/\s+/', $query) ?: [] as $term) {
                $pattern = '%' . $term . '%';
                $builder->where(function (Builder $sub) use ($pattern): void {
                    $sub->where('title', 'ILIKE', $pattern)
                        ->orWhere('description', 'ILIKE', $pattern);
                });
            }
        }

        return $this->executeSearch($request, $builder, $query, 'Regular Eloquent SQL Search (ILIKE)', 'PostgreSQL-Eloquent-ILIKE', false);
    }

    /**
     * PostgreSQL GIN full-text search with relevance ranking via ts_rank().
     */
    public function searchRanked(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        $builder = Product::query()
            ->select(['id', 'title', 'slug', 'sku', 'price', 'status', 'in_stock'])
            ->selectRaw("ts_rank(to_tsvector('english', title || ' ' || description), plainto_tsquery('english', ?)) AS _score", [$query])
            ->whereRaw("to_tsvector('english', title || ' ' || description) @@ plainto_tsquery('english', ?)", [$query])
            ->orderByDesc('_score');

        return $this->executeSearch($request, $builder, $query, 'PostgreSQL GIN + ts_rank() via Eloquent', 'PostgreSQL-GIN-ts_rank', true);
    }

    public function show(int $id): JsonResponse
    {
        $t0 = hrtime(true);

        try {
            $product = Product::findOrFail($id);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => 'Product not found',
                'project' => 'laravel-without-strata',
            ], 404);
        } catch (\Throwable) {
            return response()->json([
                'error' => 'Database unavailable',
                'project' => 'laravel-without-strata',
            ], 503);
        }

        $latencyMs = round((hrtime(true) - $t0) / 1_000_000.0, 3);

        return response()->json([
            'data' => $product,
            'meta' => [
                'project' => 'laravel-without-strata',
                'source' => 'PostgreSQL Eloquent (strata_bench_products)',
                'latency_ms' => $latencyMs,
            ],
        ]);
    }

    private function executeSearch(
        Request $request,
        Builder $builder,
        string $query,
        string $engineLabel,
        string $headerLabel,
        bool $ranked
    ): JsonResponse {
        $limit = max(1, min(100, (int) $request->query('limit', 10)));
        $offset = max(0, (int) $request->query('offset', 0));
        $status = $request->query('status');
        $inStock = $request->query('in_stock');

        $filters = [];
        if ($status !== null && $status !== '') {
            $filters['status'] = (string) $status;
            $builder->where('status', (string) $status);
        }
        if ($inStock !== null && $inStock !== '') {
            $boolStock = filter_var($inStock, FILTER_VALIDATE_BOOLEAN);
            $filters['in_stock'] = $boolStock;
            $builder->where('in_stock', $boolStock);
        }

        $t0 = hrtime(true);
        try {
            $results = $builder->offset($offset)->limit($limit)->get();
        } catch (\Throwable) {
            return response()->json([
                'error' => 'Database unavailable',
                'project' => 'laravel-without-strata',
                'engine' => $engineLabel,
            ], 503);
        }
        $latencyMs = round((hrtime(true) - $t0) / 1_000_000.0, 3);

        return response()->json([
            'data' => $results,
            'meta' => [
                'project' => 'laravel-without-strata',
                'engine' => $engineLabel,
                'query' => $query,
                'filters' => $filters,
                'limit' => $limit,
                'offset' => $offset,
                'count' => $results->count(),
                'ranked' => $ranked,
                'latency_ms' => $latencyMs,
            ],
        ])->header('X-Search-Engine', $headerLabel)
          ->header('X-Execution-Time-Ms', "{$latencyMs}ms");
    }
}
