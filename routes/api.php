<?php

use App\Http\Controllers\Api\AskController;
use App\Http\Controllers\Api\DocumentController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function () {
    Route::post('/documents', [DocumentController::class, 'store']);
    Route::post('/ask', [AskController::class, 'ask']);
});
