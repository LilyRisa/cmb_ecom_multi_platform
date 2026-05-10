<?php

namespace App\Services;

use App\Models\Tenant;

class TenantContext
{
    protected ?Tenant $tenant = null;

    public function setTenant(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function getTenant(): Tenant
    {
        if ($this->tenant) {
            return $this->tenant;
        }

        $user = auth()->user();

        if ($user && $user->tenant_id) {
            $this->tenant = Tenant::find($user->tenant_id);
        }

        if (!$this->tenant) {
            $this->tenant = Tenant::first();
        }

        if (!$this->tenant) {
            $this->tenant = Tenant::create([
                'name' => 'Default Tenant',
                'slug' => 'default',
            ]);
        }

        return $this->tenant;
    }

    public function getTenantId(): ?int
    {
        return $this->getTenant()->id;
    }
}
