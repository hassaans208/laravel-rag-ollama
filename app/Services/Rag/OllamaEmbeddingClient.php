<?php

namespace App\Services\Rag;

use App\Contracts\EmbeddingClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OllamaEmbeddingClient implements EmbeddingClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $model,
        private readonly int $timeout = 120,
    ) {}

    public function embed(string $text): array
    {
        return $this->embedBatch([$text])[0];
    }

    public function embedBatch(array $texts): array
    {
        if ($texts === []) {
            return [];
        }

        $response = Http::timeout($this->timeout)
            ->post(rtrim($this->baseUrl, '/').'/api/embed', [
                'model' => $this->model,
                'input' => array_values($texts),
            ]);

        if (! $response->ok()) {
            throw new RuntimeException('Ollama embedding request failed: '.$response->body());
        }

        $embeddings = $response->json('embeddings');

        if (! is_array($embeddings) || count($embeddings) !== count($texts)) {
            throw new RuntimeException('Ollama embedding response did not match the number of inputs.');
        }

        return $embeddings;
    }
}
