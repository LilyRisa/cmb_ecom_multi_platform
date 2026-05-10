<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TenantMiddleware
{
    /**
     * Handle an incoming request.
     * Sets tenant context for the current user.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && isset($user->tenant_id)) {
            app()->instance('tenant.id', $user->tenant_id);

            // Set tenant_id on all models that use BelongsToTenant trait
            if (method_exists(app(), 'setTenantId')) {
                app()->setTenantId($user->tenant_id);
            }
        }

        return $next($request);
    }
}
