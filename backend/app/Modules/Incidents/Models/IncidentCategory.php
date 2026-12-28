<?php

declare(strict_types=1);

namespace App\Modules\Incidents\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class IncidentCategory extends Model
{
    protected $fillable = [
        'uuid',
        'tenant_id',
        'code',
        'name',
        'description',
        'audience',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (IncidentCategory $category): void {
            if (empty($category->uuid)) {
                $category->uuid = (string) Str::uuid();
            }
            $context = app(TenantContext::class);
            if ($context->hasTenant()) {
                $category->tenant_id = $context->tenantId();
            }
        });
    }
}
