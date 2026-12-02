<?php

declare(strict_types=1);

namespace Strata\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Strata\Facades\Strata;

final class StrataSearchController
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:500'],
            'index' => ['nullable', 'string', 'alpha_dash', 'max:64'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'offset' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'status' => ['nullable', 'string', 'max:64'],
        ]);

        $query = (string) ($validated['q'] ?? '');
        $index = (string) ($validated['index'] ?? 'products');
        $limit = (int) ($validated['limit'] ?? 10);
        $offset = (int) ($validated['offset'] ?? 0);
        $status = $validated['status'] ?? null;

        $filters = [];
        if ($status !== null && $status !== '') {
            $filters['status'] = $status;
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
            'data' => $results,
            'meta' => [
                'count' => count($results),
                'query' => $query,
                'index' => $index,
                'offset' => $offset,
                'latency_ms' => $latencyMs,
            ],
        ]);
    }
}
