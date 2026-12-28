<?php

declare(strict_types=1);

namespace App\Modules\Evidence\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

/**
 * Append-only chain-of-custody ledger for digital evidence.
 */
class EvidenceCustodyEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'evidence_item_id',
        'event_type',
        'actor_user_id',
        'notes',
        'metadata',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'recorded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (EvidenceCustodyEvent $event): void {
            if (empty($event->uuid)) {
                $event->uuid = (string) Str::uuid();
            }
            if ($event->recorded_at === null) {
                $event->recorded_at = now('UTC');
            }
        });

        static::updating(function (): void {
            throw new LogicException('Evidence custody events are append-only and cannot be modified.');
        });

        static::deleting(function (): void {
            throw new LogicException('Evidence custody events are append-only and cannot be deleted.');
        });
    }
}
