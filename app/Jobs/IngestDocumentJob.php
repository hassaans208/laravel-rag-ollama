<?php

namespace App\Jobs;

use App\Contracts\EmbeddingClient;
use App\Models\Chunk;
use App\Models\Document;
use App\Services\Rag\TextChunker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class IngestDocumentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $documentId)
    {
        $this->onQueue(config('rag.ingestion_queue', 'ingestion'));
    }

    public function handle(TextChunker $chunker, EmbeddingClient $embedder): void
    {
        $document = Document::findOrFail($this->documentId);
        $document->update(['status' => Document::STATUS_PROCESSING, 'error' => null]);

        try {
            $chunks = $chunker->chunk($document->content);

            if ($chunks === []) {
                $document->update(['status' => Document::STATUS_FAILED, 'error' => 'Document produced no chunks.']);

                return;
            }

            $embeddings = $embedder->embedBatch($chunks);

            $document->chunks()->delete();

            foreach ($chunks as $index => $text) {
                Chunk::create([
                    'tenant_id' => $document->tenant_id,
                    'document_id' => $document->id,
                    'chunk_index' => $index,
                    'content' => $text,
                    'embedding' => $embeddings[$index],
                ]);
            }

            $document->update(['status' => Document::STATUS_READY]);
        } catch (Throwable $e) {
            $document->update(['status' => Document::STATUS_FAILED, 'error' => $e->getMessage()]);

            throw $e;
        }
    }
}
