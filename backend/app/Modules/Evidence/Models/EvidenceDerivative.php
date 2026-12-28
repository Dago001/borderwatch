<?php

declare(strict_types=1);

namespace App\Modules\Evidence\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EvidenceDerivative extends Model
{
    protected $fillable = [
        'uuid',
        'tenant_id',
        'evidence_item_id',
        'derivative_type',
        'mime_type',
        'file_size_bytes',
        'storage_disk',
        'storage_path',
        'sha256',
    ];

    protected $hidden = ['storage_disk', 'storage_path'];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (EvidenceDerivative $d): void {
            if (empty($d->uuid)) {
                $d->uuid = (string) Str::uuid();
            }
        });
    }

    public function evidenceItem(): BelongsTo
    {
        return $this->belongsTo(EvidenceItem::class);
    }
}
