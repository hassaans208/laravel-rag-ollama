<?php

use App\Jobs\IngestDocumentJob;
use App\Models\Document;
use App\Models\Tenant;
use App\Services\Rag\FakeEmbeddingClient;
use App\Services\Rag\Retriever;

beforeEach(function () {
    config(['rag.embedder' => 'fake', 'rag.chat_client' => 'fake']);
});

it('never lets tenant A retrieve tenant B chunks, even with highly overlapping content', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $docA = Document::create([
        'tenant_id' => $tenantA->id,
        'title' => 'Tenant A Handbook',
        'content' => 'The quarterly budget review happens every March. The finance team approves the budget.',
        'status' => Document::STATUS_PENDING,
    ]);

    $docB = Document::create([
        'tenant_id' => $tenantB->id,
        'title' => 'Tenant B Handbook',
        'content' => 'The quarterly budget review happens every March. The finance team approves the budget.',
        'status' => Document::STATUS_PENDING,
    ]);

    IngestDocumentJob::dispatchSync($docA->id);
    IngestDocumentJob::dispatchSync($docB->id);

    $embedder = new FakeEmbeddingClient;
    $retriever = app(Retriever::class);

    $queryEmbedding = $embedder->embed('quarterly budget review');

    $resultsForA = $retriever->retrieve($tenantA->id, $queryEmbedding, 'quarterly budget review', 5);
    $resultsForB = $retriever->retrieve($tenantB->id, $queryEmbedding, 'quarterly budget review', 5);

    expect($resultsForA)->not->toBeEmpty()
        ->and($resultsForB)->not->toBeEmpty();

    expect($resultsForA->pluck('document_id')->unique()->all())->toBe([$docA->id]);
    expect($resultsForB->pluck('document_id')->unique()->all())->toBe([$docB->id]);
});

it('returns the grounded fallback when asking tenant A about content that only exists for tenant B', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $docB = Document::create([
        'tenant_id' => $tenantB->id,
        'title' => 'Tenant B Secrets',
        'content' => 'The launch codes are stored in a titanium vault under the lighthouse.',
        'status' => Document::STATUS_PENDING,
    ]);

    IngestDocumentJob::dispatchSync($docB->id);

    $response = $this->withHeaders(['X-Tenant-Key' => $tenantA->api_key])
        ->postJson('/api/ask', ['question' => 'Where are the launch codes stored?']);

    $response->assertOk()
        ->assertJson(['grounded' => false])
        ->assertJsonPath('citations', []);
});
