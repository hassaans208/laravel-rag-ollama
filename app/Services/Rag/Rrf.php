<?php

namespace App\Services\Rag;

/**
 * Pure Reciprocal Rank Fusion merge: given one or more ranked candidate
 * lists (already ordered best-first), combine them into a single ranking
 * by summing 1/(k + rank) per list. Kept dependency-free so it can be unit
 * tested without touching the database.
 */
final class Rrf
{
    /**
     * @param  array<int, array<int, array<string, mixed>>>  $rankedLists  Each inner array is a list of
     *                                                                     items ordered best-first. Each item must have an 'id' key used to merge duplicates across lists.
     * @return array<int, array<string, mixed>> Merged items (each with an added 'score' key), sorted best-first.
     */
    public static function fuse(array $rankedLists, int $k = 60, ?int $limit = null): array
    {
        $merged = [];

        foreach ($rankedLists as $rankedList) {
            foreach (array_values($rankedList) as $index => $item) {
                $rank = $index + 1;
                $rrfScore = 1 / ($k + $rank);
                $id = $item['id'];

                if (! isset($merged[$id])) {
                    $merged[$id] = array_merge($item, ['score' => 0.0]);
                }

                $merged[$id]['score'] += $rrfScore;
            }
        }

        usort($merged, fn ($a, $b) => $b['score'] <=> $a['score']);

        $merged = array_values($merged);

        return $limit === null ? $merged : array_slice($merged, 0, $limit);
    }
}
