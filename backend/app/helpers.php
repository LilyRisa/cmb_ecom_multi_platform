<?php

use App\Services\TenantContext;
use App\Models\Tenant;

if (!function_exists('tenant')) {
    /**
     * Get the current tenant or create a default one.
     */
    function tenant(): Tenant
    {
        $context = app(TenantContext::class);
        return $context->getTenant();
    }
}

if (!function_exists('tenant_id')) {
    /**
     * Get the current tenant ID.
     */
    function tenant_id(): ?int
    {
        return tenant()->id ?? null;
    }
}
