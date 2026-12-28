<?php

declare(strict_types=1);

namespace App\Modules\Lifecycle\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class LegalHold extends Model
{
    protected $fillable = [
        'uuid',
        'tenant_id',
        'target_type',
        'target_uuid',
        'reference_code',
        'reason',
        'placed_by_user_id',
        'placed_at',
        'released_at',
        'released_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'placed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
        static::creating(function (LegalHold $h): void {
            if (empty($h->uuid)) {
                $h->uuid = (string) Str::uuid();
            }
            if ($h->placed_at === null) {
                $h->placed_at = now('UTC');
            }
        });
    }

    public static function hasActiveHold(int $tenantId, string $targetType, string $targetUuid): bool
    {
        return self::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('target_type', $targetType)
            ->where('target_uuid', $targetUuid)
            ->whereNull('released_at')
            ->exists();
    }
}
