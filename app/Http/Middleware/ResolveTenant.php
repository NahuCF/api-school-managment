<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function __construct(protected TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('sanctum')->user() ?? $request->user();

        if (! $user) {
            return $next($request);
        }

        $headerTenantId = $request->header('X-Tenant');

        if (! $headerTenantId) {
            return response()->json([
                'message' => 'Missing X-Tenant header.',
                'message_code' => 'tenant_header_missing',
            ], 400);
        }

        if ((string) $headerTenantId !== (string) $user->tenant_id) {
            return response()->json([
                'message' => 'Tenant mismatch.',
                'message_code' => 'tenant_mismatch',
            ], 403);
        }

        $tenant = Tenant::find($user->tenant_id);

        if (! $tenant) {
            return response()->json([
                'message' => 'Tenant not found.',
                'message_code' => 'tenant_not_found',
            ], 404);
        }

        $this->context->set($tenant);

        return $next($request);
    }
}
