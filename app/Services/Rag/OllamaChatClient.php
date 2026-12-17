<?php

namespace App\Services\Rag;

use App\Contracts\ChatClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OllamaChatClient implements ChatClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $model,
        private readonly int $timeout = 120,
    ) {}

    public function complete(string $systemPrompt, string $userPrompt): string
    {
        $response = Http::timeout($this->timeout)
            ->post(rtrim($this->baseUrl, '/').'/api/chat', [
                'model' => $this->model,
                'stream' => false,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ],
            ]);

        if (! $response->ok()) {
            throw new RuntimeException('Ollama chat request failed: '.$response->body());
        }

        return (string) $response->json('message.content', '');
    }
}
