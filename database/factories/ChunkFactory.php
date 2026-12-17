<?php

namespace Database\Factories;

use App\Models\Chunk;
use App\Models\Document;
use App\Models\Tenant;
use App\Services\Rag\FakeEmbeddingClient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Chunk>
 */
class ChunkFactory extends Factory
{
    protected $model = Chunk::class;

    public function definition(): array
    {
        $content = $this->faker->paragraph(6);

        return [
            'tenant_id' => Tenant::factory(),
            'document_id' => Document::factory(),
            'chunk_index' => 0,
            'content' => $content,
            'embedding' => (new FakeEmbeddingClient)->embed($content),
        ];
    }
}
