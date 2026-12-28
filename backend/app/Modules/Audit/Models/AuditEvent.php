<?php

declare(strict_types=1);

namespace App\Modules\Audit\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

/**
 * Append-only audit record. Updates and deletes are explicitly blocked at the model layer.
 */
class AuditEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'org_node_id',
        'actor_user_id',
        'actor_type',
        'action',
        'target_type',
        'target_id',
        'outcome',
        'correlation_id',
        'ip_address',
        'user_agent',
        'context',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (AuditEvent $event): void {
            if (empty($event->uuid)) {
                $event->uuid = (string) Str::uuid();
            }
            if ($event->occurred_at === null) {
                $event->occurred_at = now('UTC');
            }
        });

        static::updating(function (): void {
            throw new LogicException('Audit events are append-only and cannot be modified.');
        });

        static::deleting(function (): void {
            throw new LogicException('Audit events are append-only and cannot be deleted.');
        });
    }
}
