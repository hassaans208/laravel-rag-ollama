<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\IngestDocumentJob;
use App\Models\Document;
use App\Models\Tenant;
use Illuminate\Http\Request;

class DocumentController extends Controller
{
    public function store(Request $request)
    {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string|min:1',
        ]);

        $document = Document::create([
            'tenant_id' => $tenant->id,
            'title' => $validated['title'],
            'content' => $validated['content'],
            'status' => Document::STATUS_PENDING,
        ]);

        IngestDocumentJob::dispatch($document->id);

        return response()->json([
            'success' => true,
            'message' => 'Document queued for ingestion.',
            'data' => [
                'id' => $document->id,
                'title' => $document->title,
                'status' => $document->status,
            ],
        ], 202);
    }
}
