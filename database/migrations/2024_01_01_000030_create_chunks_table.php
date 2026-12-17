<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $dimensions = (int) config('rag.embedding_dimensions', 768);

        Schema::create('chunks', function (Blueprint $table) use ($dimensions) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('chunk_index');
            $table->text('content');
            $table->vector('embedding', $dimensions)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'document_id']);
        });

        // Generated full-text column + GIN index for lexical search.
        DB::statement("ALTER TABLE chunks ADD COLUMN tsv tsvector GENERATED ALWAYS AS (to_tsvector('english', content)) STORED");
        DB::statement('CREATE INDEX chunks_tsv_gin_idx ON chunks USING GIN (tsv)');

        // HNSW index for fast approximate cosine-similarity search.
        DB::statement('CREATE INDEX chunks_embedding_hnsw_idx ON chunks USING hnsw (embedding vector_cosine_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('chunks');
    }
};
