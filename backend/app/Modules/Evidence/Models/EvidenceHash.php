<?php

declare(strict_types=1);

namespace App\Modules\Evidence\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

/**
 * Append-only SHA-256 hash calculation and verification history.
 */
class EvidenceHash extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'evidence_item_id',
        'algorithm',
        'hash_value',
        'verification_result',
        'calculated_by_user_id',
        'calculated_at',
    ];

    protected function casts(): array
    {
        return [
            'calculated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (EvidenceHash $h): void {
            if (empty($h->uuid)) {
                $h->uuid = (string) Str::uuid();
            }
            if ($h->calculated_at === null) {
                $h->calculated_at = now('UTC');
            }
        });

        static::updating(function (): void {
            throw new LogicException('Evidence hash records are append-only and cannot be modified.');
        });

        static::deleting(function (): void {
            throw new LogicException('Evidence hash records are append-only and cannot be deleted.');
        });
    }
}
