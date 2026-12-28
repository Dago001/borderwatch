<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class OrgNode extends Model
{
    protected $fillable = [
        'uuid',
        'tenant_id',
        'parent_id',
        'node_type',
        'code',
        'name',
        'status',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (OrgNode $node): void {
            if (empty($node->uuid)) {
                $node->uuid = (string) Str::uuid();
            }

            /** @var TenantContext $context */
            $context = app(TenantContext::class);
            if ($context->hasTenant()) {
                // Always enforce tenant ownership from server-side TenantContext
                $node->tenant_id = $context->tenantId();
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
