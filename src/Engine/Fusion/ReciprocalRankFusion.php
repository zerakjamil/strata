<?php

declare(strict_types=1);

namespace Strata\Engine\Fusion;

final class ReciprocalRankFusion
{
    public function __construct(
        private readonly int $k = 60
    ) {
        if ($this->k <= 0) {
            throw new \InvalidArgumentException('RRF smoothing constant k must be greater than zero.');
        }
    }

    /**
     * Combine multiple ranked score maps using Reciprocal Rank Fusion: sum(1 / (k + rank)).
     *
     * @param array<string, array<int, float>> $rankedLists
     * @return array<int, float>
     */
    public function fuse(array $rankedLists, int $limit = 20): array
    {
        $rrfScores = [];

        foreach ($rankedLists as $list) {
            arsort($list);
            $rank = 1;

            foreach ($list as $docId => $score) {
                if (!isset($rrfScores[$docId])) {
                    $rrfScores[$docId] = 0.0;
                }

                $rrfScores[$docId] += 1.0 / ($this->k + $rank);
                $rank++;
            }
        }

        arsort($rrfScores);

        if ($limit > 0 && count($rrfScores) > $limit) {
            return array_slice($rrfScores, 0, $limit, true);
        }

        return $rrfScores;
    }
}
