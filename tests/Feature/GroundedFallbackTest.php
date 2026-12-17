<?php

use App\Contracts\ChatClient;
use App\Models\Tenant;

beforeEach(function () {
    config(['rag.embedder' => 'fake', 'rag.chat_client' => 'fake']);
});

it('returns an explicit fallback answer when the tenant has no ingested documents', function () {
    $tenant = Tenant::factory()->create();

    $response = $this->withHeaders(['X-Tenant-Key' => $tenant->api_key])
        ->postJson('/api/ask', ['question' => 'What is your refund policy?']);

    $response->assertOk()
        ->assertJson([
            'success' => true,
            'grounded' => false,
            'citations' => [],
        ])
        ->assertJsonPath('answer', "I couldn't find relevant information in your documents to answer this question.");
});

it('never calls the chat model when there is no retrieved context', function () {
    $tenant = Tenant::factory()->create();

    $spy = Mockery::spy(ChatClient::class);
    app()->instance(ChatClient::class, $spy);

    $this->withHeaders(['X-Tenant-Key' => $tenant->api_key])
        ->postJson('/api/ask', ['question' => 'Anything at all?'])
        ->assertOk();

    $spy->shouldNotHaveReceived('complete');
});
