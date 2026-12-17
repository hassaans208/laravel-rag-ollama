<?php

namespace App\Services\Rag;

use App\Contracts\ChatClient;

/**
 * Deterministic stand-in for the LLM used in tests/CI. It never invents
 * facts: it only ever echoes back content it was actually given in the
 * user prompt, so tests can assert groundedness without a real model.
 */
class FakeChatClient implements ChatClient
{
    public function complete(string $systemPrompt, string $userPrompt): string
    {
        return 'Based on the provided context: '.$userPrompt;
    }
}
