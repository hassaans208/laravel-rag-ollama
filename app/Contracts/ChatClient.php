<?php

namespace App\Contracts;

interface ChatClient
{
    public function complete(string $systemPrompt, string $userPrompt): string;
}
