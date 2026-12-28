<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Iam\Models\Membership;
use App\Modules\Tenancy\Models\Tenant;

final class TenantContext
{
    private ?Tenant $tenant = null;

    private ?Membership $membership = null;

    private bool $enforced = false;

    public function set(Tenant $tenant, ?Membership $membership = null): void
    {
        $this->tenant = $tenant;
        $this->membership = $membership;
        $this->enforced = true;
    }

    public function clear(): void
    {
        $this->tenant = null;
        $this->membership = null;
        $this->enforced = false;
    }

    public function enableEnforcement(): void
    {
        $this->enforced = true;
    }

    public function isEnforced(): bool
    {
        return $this->enforced;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function tenantId(): ?int
    {
        return $this->tenant?->id;
    }

    public function membership(): ?Membership
    {
        return $this->membership;
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }
}
