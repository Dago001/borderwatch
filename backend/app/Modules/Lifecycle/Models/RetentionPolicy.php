<?php

declare(strict_types=1);

namespace App\Modules\Lifecycle\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class RetentionPolicy extends Model
{
    protected $fillable = [
        'uuid',
        'tenant_id',
        'record_type',
        'data_classification',
        'lawful_purpose',
        'retention_days',
        'archive_before_delete',
    ];

    protected function casts(): array
    {
        return [
            'retention_days' => 'integer',
            'archive_before_delete' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
        static::creating(function (RetentionPolicy $p): void {
            if (empty($p->uuid)) {
                $p->uuid = (string) Str::uuid();
            }
        });
    }
}
