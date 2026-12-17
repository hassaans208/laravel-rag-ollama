<?php

namespace App\Console\Commands;

use App\Contracts\EmbeddingClient;
use App\Models\Chunk;
use App\Models\Document;
use App\Models\Tenant;
use App\Services\Rag\AskService;
use App\Services\Rag\TextChunker;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RagEvalCommand extends Command
{
    protected $signature = 'rag:eval
        {--file= : Path to the golden eval JSON file (defaults to tests/evals/golden.json)}
        {--fresh : Re-ingest the fixture documents even if they already exist}';

    protected $description = 'Run the RAG golden-set evaluation and print hit rate@5 and pass rate.';

    public function handle(TextChunker $chunker, EmbeddingClient $embedder, AskService $askService): int
    {
        $path = $this->option('file') ?: base_path('tests/evals/golden.json');

        if (! file_exists($path)) {
            $this->error("Golden eval file not found: {$path}");

            return self::FAILURE;
        }

        $golden = json_decode((string) file_get_contents($path), true);
        $fixtures = $golden['fixtures'] ?? [];
        $cases = $golden['cases'] ?? [];

        $tenant = Tenant::query()->firstOrCreate(
            ['slug' => 'rag-eval'],
            ['name' => 'RAG Eval', 'api_key' => Str::random(40)],
        );

        $this->ingestFixtures($tenant, $fixtures, $chunker, $embedder, (bool) $this->option('fresh'));

        $rows = [];
        $hits = 0;
        $hitEligible = 0;
        $passes = 0;

        foreach ($cases as $case) {
            $result = $askService->answer($tenant->id, $case['question']);

            $hit = null;

            if ($case['should_find']) {
                $hitEligible++;
                $expectedDocument = Document::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('title', $case['expected_doc_title'])
                    ->first();

                $hit = $expectedDocument && in_array($expectedDocument->id, $result['retrieved_document_ids'], true);
                $hits += $hit ? 1 : 0;
            }

            $pass = $this->caseIsPass($case, $result);
            $passes += $pass ? 1 : 0;

            $rows[] = [
                $case['id'],
                Str::limit($case['question'], 45),
                $case['should_find'] ? 'yes' : 'no',
                $hit === null ? 'n/a' : ($hit ? 'hit' : 'miss'),
                $pass ? 'pass' : 'fail',
            ];
        }

        $this->table(['#', 'Question', 'Should Find', 'Hit@5', 'Pass'], $rows);

        $totalCases = count($cases);
        $hitRate = $hitEligible > 0 ? round(($hits / $hitEligible) * 100, 1) : 0.0;
        $passRate = $totalCases > 0 ? round(($passes / $totalCases) * 100, 1) : 0.0;

        $this->newLine();
        $this->info("Hit rate@5: {$hits}/{$hitEligible} ({$hitRate}%)");
        $this->info("Pass rate: {$passes}/{$totalCases} ({$passRate}%)");

        return self::SUCCESS;
    }

    private function caseIsPass(array $case, array $result): bool
    {
        if ($case['should_find'] === false) {
            return $result['grounded'] === false;
        }

        if (! $result['grounded']) {
            return false;
        }

        $answer = mb_strtolower($result['answer']);

        foreach ($case['expected_keywords'] as $keyword) {
            if (str_contains($answer, mb_strtolower($keyword))) {
                return true;
            }
        }

        return false;
    }

    private function ingestFixtures(Tenant $tenant, array $fixtures, TextChunker $chunker, EmbeddingClient $embedder, bool $fresh): void
    {
        $alreadyIngested = Document::query()->where('tenant_id', $tenant->id)->exists();

        if ($alreadyIngested && ! $fresh) {
            return;
        }

        Chunk::query()->where('tenant_id', $tenant->id)->delete();
        Document::query()->where('tenant_id', $tenant->id)->delete();

        foreach ($fixtures as $fixture) {
            $document = Document::create([
                'tenant_id' => $tenant->id,
                'title' => $fixture['title'],
                'content' => $fixture['content'],
                'status' => Document::STATUS_PROCESSING,
            ]);

            $chunks = $chunker->chunk($document->content);
            $embeddings = $embedder->embedBatch($chunks);

            foreach ($chunks as $index => $text) {
                Chunk::create([
                    'tenant_id' => $tenant->id,
                    'document_id' => $document->id,
                    'chunk_index' => $index,
                    'content' => $text,
                    'embedding' => $embeddings[$index],
                ]);
            }

            $document->update(['status' => Document::STATUS_READY]);
        }
    }
}
