<?php

use App\Models\Chunk;
use App\Models\Document;
use App\Models\Tenant;

beforeEach(function () {
    config(['rag.embedder' => 'fake', 'rag.chat_client' => 'fake']);
});

it('rejects requests without a tenant key', function () {
    $this->postJson('/api/documents', ['title' => 'Doc', 'content' => 'Some content.'])
        ->assertStatus(401);
});

it('rejects requests with an invalid tenant key', function () {
    $this->withHeaders(['X-Tenant-Key' => 'not-a-real-key'])
        ->postJson('/api/documents', ['title' => 'Doc', 'content' => 'Some content.'])
        ->assertStatus(401);
});

it('validates required fields', function () {
    $tenant = Tenant::factory()->create();

    $this->withHeaders(['X-Tenant-Key' => $tenant->api_key])
        ->postJson('/api/documents', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['title', 'content']);
});

it('queues ingestion and chunks the document into the database', function () {
    $tenant = Tenant::factory()->create();

    $response = $this->withHeaders(['X-Tenant-Key' => $tenant->api_key])
        ->postJson('/api/documents', [
            'title' => 'Onboarding Guide',
            'content' => 'Welcome to the team. Please set up your laptop and read the handbook.',
        ]);

    $response->assertStatus(202)
        ->assertJsonPath('data.title', 'Onboarding Guide');

    $document = Document::where('tenant_id', $tenant->id)->firstOrFail();

    expect($document->status)->toBe(Document::STATUS_READY);
    expect(Chunk::where('document_id', $document->id)->count())->toBeGreaterThan(0);
    expect(Chunk::where('document_id', $document->id)->whereNull('embedding')->exists())->toBeFalse();
});
