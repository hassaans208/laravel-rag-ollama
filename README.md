# laravel-rag-ollama

A multi-tenant Retrieval-Augmented Generation (RAG) API built on **Laravel**, **PostgreSQL + pgvector**, **Redis**, and **Ollama**. Documents are chunked, embedded, and indexed per tenant; questions are answered strictly from retrieved context, with citations, or with an explicit "couldn't find" fallback.

## Architecture

### Ingestion

```mermaid
flowchart LR
    A[POST /api/documents] -->|validate + store| B[(documents table)]
    A -->|dispatch| C[IngestDocumentJob\non Redis queue]
    C --> D[TextChunker\nparagraph + word-overlap]
    D --> E[OllamaEmbeddingClient\nnomic-embed-text, 768-dim]
    E --> F[(chunks table\nvector + tsvector)]
    C -->|status: ready / failed| B
```

### Query

```mermaid
flowchart LR
    Q[POST /api/ask] --> R[ResolveTenant middleware\nX-Tenant-Key]
    R --> S[Embed question\nOllamaEmbeddingClient]
    S --> T[Retriever]
    T --> V[pgvector cosine search\nORDER BY embedding <=> query]
    T --> W[Postgres full-text search\nts_rank / plainto_tsquery]
    V --> X[Reciprocal Rank Fusion]
    W --> X
    X -->|top N chunks, scoped to tenant_id| Y{Any results?}
    Y -->|no| Z["couldn't find" fallback, grounded=false"]
    Y -->|yes| AA[OllamaChatClient\nanswer from context only]
    AA --> AB[answer + citations, grounded=true]
```

## Quickstart

```bash
cp .env.example .env
docker compose up --build
```

This starts:

| Service | Purpose | Port |
|---|---|---|
| `app` | Laravel API (serves HTTP + runs the ingestion queue worker) | `8000` |
| `db` | `pgvector/pgvector:pg16` — Postgres with the `vector` extension | `5433` → `5432` |
| `redis` | `redis:7-alpine` — ingestion job queue | `6380` → `6379` |
| `ollama` | `ollama/ollama` — pulls `nomic-embed-text` and `llama3.1:8b` on first boot | `11434` |

The `app` container waits for Postgres, runs migrations, starts a queue worker for the `ingestion` queue, and serves the API on `http://localhost:8000`. The `ollama` container pulls both models on first start — this can take several minutes depending on bandwidth.

### Creating a tenant

The seed/first tenant isn't auto-created. Use tinker (or a seeder) inside the running container:

```bash
docker compose exec app php artisan tinker --execute="
    \$t = App\Models\Tenant::create(['name' => 'Acme Inc']);
    echo \$t->api_key;
"
```

Use the printed `api_key` as the `X-Tenant-Key` header on every request below.

### Ingesting a document

```bash
curl -X POST http://localhost:8000/api/documents \
  -H "X-Tenant-Key: <api_key>" \
  -H "Content-Type: application/json" \
  -d '{"title": "Refund Policy", "content": "We offer a 30-day money-back guarantee..."}'
```

### Asking a question

```bash
curl -X POST http://localhost:8000/api/ask \
  -H "X-Tenant-Key: <api_key>" \
  -H "Content-Type: application/json" \
  -d '{"question": "How long is the money-back guarantee?"}'
```

Response shape:

```json
{
  "success": true,
  "answer": "You have 30 days to request a refund... [1]",
  "citations": [
    {"ref": 1, "document_id": 1, "document_title": "Refund Policy", "chunk_id": 3, "excerpt": "We offer a 30-day..."}
  ],
  "grounded": true
}
```

When no relevant chunks are retrieved, the API returns `grounded: false` and an explicit fallback answer instead of letting the model guess.

## Design decisions

- **pgvector over a dedicated vector DB.** Keeping embeddings in the same Postgres instance as the relational data (tenants/documents/chunks) means tenant scoping, foreign keys, and transactions all work for free — no dual-write consistency problem between a vector store and the system of record.
- **Hybrid search + Reciprocal Rank Fusion.** Pure vector search misses exact keyword/number/code matches (e.g. "429", "AES-256"); pure full-text search misses paraphrases. RRF (`score += 1/(k + rank)`, `k=60`) merges both ranked lists without needing to normalize or calibrate the two very different score scales.
- **Chunking: ~220 words with 40-word overlap, paragraph-aware.** Paragraphs are kept intact when they fit; overlong paragraphs are split into overlapping word windows. Overlap prevents a fact from being severed exactly at a chunk boundary and losing retrievability.
- **Tenant isolation is enforced in the query, not just by convention.** Every retrieval query takes an explicit `tenant_id` and filters on it directly in the vector/full-text SQL — isolation doesn't rely on a global scope that a forgotten `withoutGlobalScope` could silently bypass. [`TenantIsolationTest`](tests/Feature/TenantIsolationTest.php) proves tenant A can't retrieve tenant B's chunks even when the content is near-identical.
- **Explicit grounded fallback.** `AskService` returns the "couldn't find" fallback *before* ever calling the chat model when retrieval returns zero chunks — the LLM is never given the chance to hallucinate an answer from nothing.
- **Fake embedder/chat client in tests.** `EmbeddingClient`/`ChatClient` are interfaces; tests and CI bind `FakeEmbeddingClient` (deterministic bag-of-words hashing) and `FakeChatClient` (echoes back the context it was given) so the whole pipeline — chunking, hybrid retrieval, RRF, grounding — is exercised without a live Ollama server.

## Testing

```bash
docker compose exec app ./vendor/bin/pest
```

Covers: `TextChunker` paragraph/overlap behavior, RRF merge ranking, tenant isolation with a fake embedder, the grounded fallback path (and that the chat model is never called when there's no context), and the `/api/documents` + `/api/ask` HTTP surface (auth, validation, end-to-end ingest-then-ask).

CI (`.github/workflows/tests.yml`) runs the same suite against a real `pgvector/pgvector:pg16` service container on every push/PR, since the hybrid retriever depends on real `vector`/`tsvector` SQL that SQLite can't execute.

## Evaluation

```bash
docker compose exec app php artisan rag:eval
```

`tests/evals/golden.json` ships 6 fixture documents (a fictional SaaS's pricing, refunds, backups, rate limits, security, and support docs) and 28 question/answer pairs — 25 answerable, 3 deliberately unanswerable to test the fallback path. The command ingests the fixtures (once; pass `--fresh` to re-ingest), runs every question through the real `/api/ask` pipeline, and prints:

```
Hit rate@5: 25/25 (100.0%)
Pass rate: 28/28 (100.0%)
```

- **Hit rate@5** — for answerable questions, how often the retriever's top-5 results include at least one chunk from the expected source document.
- **Pass rate** — for answerable questions, whether the generated answer contains an expected keyword; for unanswerable questions, whether the pipeline correctly fell back instead of fabricating an answer.

With `RAG_EMBEDDER=fake` (the test default), results are deterministic. Run against the real `ollama` service (`RAG_EMBEDDER=ollama RAG_CHAT_CLIENT=ollama`) to evaluate actual model quality.
