<?php

return [
    'embedder' => env('RAG_EMBEDDER', 'ollama'), // ollama|fake
    'chat_client' => env('RAG_CHAT_CLIENT', 'ollama'), // ollama|fake

    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'http://ollama:11434'),
        'embed_model' => env('OLLAMA_EMBED_MODEL', 'nomic-embed-text'),
        'chat_model' => env('OLLAMA_CHAT_MODEL', 'llama3.1:8b'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 120),
    ],

    'embedding_dimensions' => (int) env('RAG_EMBEDDING_DIMENSIONS', 768),

    'chunking' => [
        'max_words' => (int) env('RAG_CHUNK_MAX_WORDS', 220),
        'overlap_words' => (int) env('RAG_CHUNK_OVERLAP_WORDS', 40),
    ],

    'retrieval' => [
        'vector_k' => (int) env('RAG_VECTOR_K', 20),
        'text_k' => (int) env('RAG_TEXT_K', 20),
        'rrf_k' => (int) env('RAG_RRF_K', 60),
        'top_n' => (int) env('RAG_TOP_N', 5),
    ],

    'ingestion_queue' => env('RAG_INGESTION_QUEUE', 'ingestion'),
];
