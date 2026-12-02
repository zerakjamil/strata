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
        $validated = $this->validateSearchParams($request);
        $query = trim((string) ($validated['q'] ?? ''));
        $builder = Product::query()->select(['id', 'title', 'slug', 'sku', 'price', 'status', 'in_stock']);

        if ($query !== '') {
            foreach (preg_split('/\s+/', $query) ?: [] as $term) {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
                $pattern = '%' . $escaped . '%';
                $builder->where(function (Builder $sub) use ($pattern): void {
                    $sub->where('title', 'ILIKE', $pattern)
                        ->orWhere('description', 'ILIKE', $pattern);
                });
            }
        }

        return $this->executeSearch($validated, $builder, $query, 'Regular Eloquent SQL Search (ILIKE)', 'PostgreSQL-Eloquent-ILIKE', false);
    }

    /**
     * PostgreSQL GIN full-text search with relevance ranking via ts_rank().
     */
    public function searchRanked(Request $request): JsonResponse
    {
        $validated = $this->validateSearchParams($request);
        $query = trim((string) ($validated['q'] ?? ''));

        if ($query === '') {
            return $this->executeSearch($validated, Product::query()->whereRaw('1 = 0'), '', 'PostgreSQL GIN + ts_rank() via Eloquent', 'PostgreSQL-GIN-ts_rank', false);
        }

        $builder = Product::query()
            ->select(['id', 'title', 'slug', 'sku', 'price', 'status', 'in_stock'])
            ->selectRaw("ts_rank(to_tsvector('english', title || ' ' || description), plainto_tsquery('english', ?)) AS _score", [$query])
            ->whereRaw("to_tsvector('english', title || ' ' || description) @@ plainto_tsquery('english', ?)", [$query])
            ->orderByDesc('_score');

        return $this->executeSearch($validated, $builder, $query, 'PostgreSQL GIN + ts_rank() via Eloquent', 'PostgreSQL-GIN-ts_rank', true);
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

    /**
     * @return array<string, mixed>
     */
    private function validateSearchParams(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:500'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'offset' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'status' => ['nullable', 'string', 'max:64'],
            'in_stock' => ['nullable', 'in:true,false,1,0'],
        ]);
    }

    /**
     * @param array<string, mixed> $validated
     */
    private function executeSearch(
        array $validated,
        Builder $builder,
        string $query,
        string $engineLabel,
        string $headerLabel,
        bool $ranked
    ): JsonResponse {
        $limit = (int) ($validated['limit'] ?? 10);
        $offset = (int) ($validated['offset'] ?? 0);
        $status = $validated['status'] ?? null;
        $inStock = $validated['in_stock'] ?? null;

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
