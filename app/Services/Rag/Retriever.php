<?php

namespace App\Services\Rag;

use App\Models\Chunk;
use Illuminate\Support\Collection;
use Pgvector\Laravel\Vector;

/**
 * Hybrid retriever combining pgvector cosine similarity (semantic recall)
 * with PostgreSQL full-text search (lexical/keyword recall), merged with
 * Reciprocal Rank Fusion. Every query is strictly scoped to a single
 * tenant_id so one tenant's documents can never leak into another's
 * results, even if the vector/text candidate sets overlap in id space.
 */
class Retriever
{
    public function __construct(
        private readonly int $vectorK = 20,
        private readonly int $textK = 20,
        private readonly int $rrfK = 60,
    ) {}

    /**
     * @param  array<int, float>  $queryEmbedding
     * @return Collection<int, array{chunk_id: int, document_id: int, content: string, score: float}>
     */
    public function retrieve(int $tenantId, array $queryEmbedding, string $queryText, int $limit = 5): Collection
    {
        $vectorRanked = $this->toArrayList($this->vectorSearch($tenantId, $queryEmbedding));
        $textRanked = $this->toArrayList($this->textSearch($tenantId, $queryText));

        $fused = Rrf::fuse([$vectorRanked, $textRanked], $this->rrfK, $limit);

        return collect($fused)->map(fn (array $row) => [
            'chunk_id' => (int) $row['id'],
            'document_id' => (int) $row['document_id'],
            'content' => $row['content'],
            'score' => $row['score'],
        ])->values();
    }

    /**
     * @param  array<int, float>  $queryEmbedding
     * @return Collection<int, object>
     */
    private function vectorSearch(int $tenantId, array $queryEmbedding): Collection
    {
        if ($queryEmbedding === []) {
            return collect();
        }

        $vector = new Vector($queryEmbedding);

        return Chunk::query()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('embedding')
            ->selectRaw('id, document_id, content, 1 - (embedding <=> ?) as score', [$vector])
            ->orderByRaw('embedding <=> ?', [$vector])
            ->limit($this->vectorK)
            ->get();
    }

    private function textSearch(int $tenantId, string $queryText): Collection
    {
        $query = trim($queryText);

        if ($query === '') {
            return collect();
        }

        return Chunk::query()
            ->where('tenant_id', $tenantId)
            ->whereRaw("tsv @@ plainto_tsquery('english', ?)", [$query])
            ->selectRaw("id, document_id, content, ts_rank(tsv, plainto_tsquery('english', ?)) as score", [$query])
            ->orderByDesc('score')
            ->limit($this->textK)
            ->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function toArrayList(Collection $rows): array
    {
        return $rows->map(fn ($row) => [
            'id' => $row->id,
            'document_id' => $row->document_id,
            'content' => $row->content,
        ])->all();
    }
}
