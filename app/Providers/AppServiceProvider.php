<?php

namespace App\Providers;

use App\Contracts\ChatClient;
use App\Contracts\EmbeddingClient;
use App\Services\Rag\FakeChatClient;
use App\Services\Rag\FakeEmbeddingClient;
use App\Services\Rag\OllamaChatClient;
use App\Services\Rag\OllamaEmbeddingClient;
use App\Services\Rag\Retriever;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(EmbeddingClient::class, function () {
            if (config('rag.embedder') === 'fake') {
                return new FakeEmbeddingClient(config('rag.embedding_dimensions', 768));
            }

            return new OllamaEmbeddingClient(
                config('rag.ollama.base_url'),
                config('rag.ollama.embed_model'),
                config('rag.ollama.timeout'),
            );
        });

        $this->app->singleton(ChatClient::class, function () {
            if (config('rag.chat_client') === 'fake') {
                return new FakeChatClient;
            }

            return new OllamaChatClient(
                config('rag.ollama.base_url'),
                config('rag.ollama.chat_model'),
                config('rag.ollama.timeout'),
            );
        });

        $this->app->singleton(Retriever::class, fn () => new Retriever(
            config('rag.retrieval.vector_k', 20),
            config('rag.retrieval.text_k', 20),
            config('rag.retrieval.rrf_k', 60),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
