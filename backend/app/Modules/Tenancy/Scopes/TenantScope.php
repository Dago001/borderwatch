<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Scopes;

use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Fail-closed global tenant scope.
 * When a TenantContext is set, scopes all queries to tenant_id.
 * When enforcement is active (HTTP/jobs) and no tenant is bound, forces 0 rows (1 = 0).
 */
final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        if ($context->hasTenant()) {
            $builder->where($model->getTable().'.tenant_id', $context->tenantId());
            return;
        }

        if ($context->isEnforced()) {
            $builder->whereRaw('1 = 0');
        }
    }
}
