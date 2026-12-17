<?php

namespace App\Services\Rag;

use App\Contracts\ChatClient;
use App\Contracts\EmbeddingClient;
use App\Models\Document;

/**
 * Orchestrates a single grounded question-answer turn: embed the question,
 * retrieve candidate chunks for the tenant, and either return the explicit
 * "couldn't find" fallback or ask the chat model to answer strictly from
 * the retrieved context. Shared by the HTTP /api/ask endpoint and the
 * rag:eval command so both exercise the exact same pipeline.
 */
class AskService
{
    private const FALLBACK_ANSWER = "I couldn't find relevant information in your documents to answer this question.";

    public function __construct(
        private readonly EmbeddingClient $embedder,
        private readonly ChatClient $chatClient,
        private readonly Retriever $retriever,
    ) {}

    /**
     * @return array{answer: string, citations: array<int, array<string, mixed>>, grounded: bool, retrieved_document_ids: array<int, int>}
     */
    public function answer(int $tenantId, string $question, ?int $topN = null): array
    {
        $topN ??= (int) config('rag.retrieval.top_n', 5);

        $queryEmbedding = $this->embedder->embed($question);
        $results = $this->retriever->retrieve($tenantId, $queryEmbedding, $question, $topN);
        $retrievedDocumentIds = $results->pluck('document_id')->unique()->values()->all();

        if ($results->isEmpty()) {
            return [
                'answer' => self::FALLBACK_ANSWER,
                'citations' => [],
                'grounded' => false,
                'retrieved_document_ids' => [],
            ];
        }

        $documentTitles = Document::query()
            ->whereIn('id', $results->pluck('document_id')->unique())
            ->pluck('title', 'id');

        $context = $results->values()->map(
            fn (array $chunk, int $i) => sprintf('[%d] %s', $i + 1, $chunk['content'])
        )->implode("\n\n");

        $systemPrompt = <<<'PROMPT'
            You are a precise assistant answering questions using ONLY the numbered
            context blocks provided by the user. Cite the sources you used with
            bracketed numbers like [1] or [2]. If the context does not contain the
            answer, say plainly that you could not find the answer in the provided
            documents. Never use outside knowledge.
            PROMPT;

        $userPrompt = "Context:\n{$context}\n\nQuestion: {$question}";

        $answer = $this->chatClient->complete($systemPrompt, $userPrompt);

        $citations = $results->values()->map(fn (array $chunk, int $i) => [
            'ref' => $i + 1,
            'document_id' => $chunk['document_id'],
            'document_title' => $documentTitles->get($chunk['document_id']),
            'chunk_id' => $chunk['chunk_id'],
            'excerpt' => str($chunk['content'])->limit(240)->toString(),
        ])->all();

        return [
            'answer' => $answer,
            'citations' => $citations,
            'grounded' => true,
            'retrieved_document_ids' => $retrievedDocumentIds,
        ];
    }
}
