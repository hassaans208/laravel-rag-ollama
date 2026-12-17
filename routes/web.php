<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'service' => 'laravel-rag-ollama',
    'docs' => 'See README.md for the /api/documents and /api/ask endpoints.',
]));
