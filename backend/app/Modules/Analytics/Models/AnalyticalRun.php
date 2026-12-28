<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AnalyticalRun extends Model
{
    protected $fillable = [
        'uuid',
        'tenant_id',
        'requested_by_user_id',
        'status',
        'days_window',
        'duplicate_radius_km',
        'result_payload',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'days_window' => 'integer',
            'duplicate_radius_km' => 'float',
            'result_payload' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
        static::creating(function (AnalyticalRun $run): void {
            if (empty($run->uuid)) {
                $run->uuid = (string) Str::uuid();
            }
        });
    }
}
