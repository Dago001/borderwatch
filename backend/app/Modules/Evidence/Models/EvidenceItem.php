<?php

declare(strict_types=1);

namespace App\Modules\Evidence\Models;

use App\Modules\Incidents\Models\Incident;
use App\Modules\Tenancy\Scopes\TenantScope;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class EvidenceItem extends Model
{
    protected $fillable = [
        'uuid',
        'tenant_id',
        'evidence_reference',
        'incident_id',
        'community_submission_id',
        'uploaded_by_user_id',
        'original_filename',
        'declared_mime_type',
        'detected_mime_type',
        'file_size_bytes',
        'storage_disk',
        'storage_path',
        'source_declaration',
        'client_sha256',
        'server_sha256',
        'capture_metadata',
        'review_status',
        'received_at',
    ];

    protected $hidden = [
        'storage_disk',
        'storage_path',
    ];

    protected function casts(): array
    {
        return [
            'file_size_bytes' => 'integer',
            'capture_metadata' => 'array',
            'received_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (EvidenceItem $item): void {
            if (empty($item->uuid)) {
                $item->uuid = (string) Str::uuid();
            }
            $context = app(TenantContext::class);
            if ($context->hasTenant()) {
                $item->tenant_id = $context->tenantId();
            }
        });
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    public function derivatives(): HasMany
    {
        return $this->hasMany(EvidenceDerivative::class);
    }

    public function hashes(): HasMany
    {
        return $this->hasMany(EvidenceHash::class)->orderBy('calculated_at');
    }

    public function custodyEvents(): HasMany
    {
        return $this->hasMany(EvidenceCustodyEvent::class)->orderBy('recorded_at');
    }
}
