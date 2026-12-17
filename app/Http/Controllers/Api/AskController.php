<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Rag\AskService;
use Illuminate\Http\Request;

class AskController extends Controller
{
    public function __construct(private readonly AskService $askService) {}

    public function ask(Request $request)
    {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');

        $validated = $request->validate([
            'question' => 'required|string|min:1',
        ]);

        $result = $this->askService->answer($tenant->id, $validated['question']);

        return response()->json([
            'success' => true,
            'answer' => $result['answer'],
            'citations' => $result['citations'],
            'grounded' => $result['grounded'],
        ]);
    }
}
