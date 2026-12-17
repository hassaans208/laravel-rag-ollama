<?php

namespace App\Services\Rag;

use App\Contracts\EmbeddingClient;

/**
 * Deterministic bag-of-words hashing embedder used in tests and CI so the
 * suite never depends on a running Ollama server. Semantically similar text
 * (shared words) produces cosine-similar vectors, which is enough to exercise
 * retrieval, ranking and tenant-isolation logic without a real model.
 */
class FakeEmbeddingClient implements EmbeddingClient
{
    public function __construct(private readonly int $dimensions = 768) {}

    public function embed(string $text): array
    {
        $vector = array_fill(0, $this->dimensions, 0.0);

        $words = preg_split('/[^a-z0-9]+/i', mb_strtolower($text)) ?: [];

        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }

            $bucket = crc32($word) % $this->dimensions;
            $vector[$bucket] += 1.0;
        }

        $norm = sqrt(array_sum(array_map(fn ($v) => $v * $v, $vector)));

        if ($norm > 0.0) {
            $vector = array_map(fn ($v) => $v / $norm, $vector);
        }

        return $vector;
    }

    public function embedBatch(array $texts): array
    {
        return array_map($this->embed(...), $texts);
    }
}
