<?php

use App\Models\Tenant;

beforeEach(function () {
    config(['rag.embedder' => 'fake', 'rag.chat_client' => 'fake']);
});

it('answers a grounded question with citations after ingesting a document', function () {
    $tenant = Tenant::factory()->create();

    $this->withHeaders(['X-Tenant-Key' => $tenant->api_key])
        ->postJson('/api/documents', [
            'title' => 'Refund Policy',
            'content' => 'We offer a 30 day money back guarantee on all new subscriptions.',
        ])
        ->assertStatus(202);

    $response = $this->withHeaders(['X-Tenant-Key' => $tenant->api_key])
        ->postJson('/api/ask', ['question' => 'How long is the money back guarantee?']);

    $response->assertOk()
        ->assertJsonPath('grounded', true)
        ->assertJsonCount(1, 'citations')
        ->assertJsonPath('citations.0.document_title', 'Refund Policy');

    expect($response->json('answer'))->toContain('30 day money back guarantee');
});

it('requires a tenant key to ask a question', function () {
    $this->postJson('/api/ask', ['question' => 'Anything?'])
        ->assertStatus(401);
});

it('validates the question field', function () {
    $tenant = Tenant::factory()->create();

    $this->withHeaders(['X-Tenant-Key' => $tenant->api_key])
        ->postJson('/api/ask', [])
        ->assertStatus(422);
});
