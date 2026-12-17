<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the calling tenant from the X-Tenant-Key header and attaches it
 * to the request. Every downstream controller/service must read the tenant
 * from here rather than trusting any tenant_id supplied in the request body,
 * so a caller can never read or write another tenant's data.
 */
class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('X-Tenant-Key');

        if (! is_string($key) || $key === '') {
            return response()->json([
                'success' => false,
                'message' => 'Missing X-Tenant-Key header.',
            ], 401);
        }

        $tenant = Tenant::query()->where('api_key', $key)->first();

        if (! $tenant) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid tenant API key.',
            ], 401);
        }

        $request->attributes->set('tenant', $tenant);

        return $next($request);
    }
}
