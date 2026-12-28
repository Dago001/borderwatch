<?php

declare(strict_types=1);

namespace App\Modules\Incidents\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

/**
 * Append-only snapshot of every submitted/amended incident version.
 */
class IncidentRevision extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'incident_id',
        'version',
        'changed_by_user_id',
        'change_reason',
        'snapshot',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'recorded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (IncidentRevision $rev): void {
            if (empty($rev->uuid)) {
                $rev->uuid = (string) Str::uuid();
            }
            if ($rev->recorded_at === null) {
                $rev->recorded_at = now('UTC');
            }
        });

        static::updating(function (): void {
            throw new LogicException('Incident revisions are immutable and cannot be modified.');
        });

        static::deleting(function (): void {
            throw new LogicException('Incident revisions are immutable and cannot be deleted.');
        });
    }
}
