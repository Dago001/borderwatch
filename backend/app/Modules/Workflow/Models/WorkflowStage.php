<?php

declare(strict_types=1);

namespace App\Modules\Workflow\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class WorkflowStage extends Model
{
    protected $fillable = [
        'uuid',
        'tenant_id',
        'code',
        'name',
        'sort_order',
        'is_initial',
        'is_terminal',
        'requires_separation_of_duties',
    ];

    protected function casts(): array
    {
        return [
            'is_initial' => 'boolean',
            'is_terminal' => 'boolean',
            'requires_separation_of_duties' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (WorkflowStage $stage): void {
            if (empty($stage->uuid)) {
                $stage->uuid = (string) Str::uuid();
            }
            $context = app(TenantContext::class);
            if ($context->hasTenant()) {
                $stage->tenant_id = $context->tenantId();
            }
        });
    }
}
