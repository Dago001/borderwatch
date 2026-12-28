<?php

declare(strict_types=1);

namespace App\Modules\Community\Models;

use App\Modules\Incidents\Models\Incident;
use App\Modules\Incidents\Models\IncidentCategory;
use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CommunitySubmission extends Model
{
    protected $fillable = [
        'uuid',
        'tenant_id',
        'reference_number',
        'reporter_id',
        'category_id',
        'verification_status',
        'description',
        'country_code',
        'administrative_area',
        'community_name',
        'location_description',
        'latitude',
        'longitude',
        'preferred_language',
        'approximate_occurred_at',
        'received_at',
        'linked_incident_id',
        'reviewed_by_user_id',
        'closure_reason',
        'public_status_message',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'approximate_occurred_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (CommunitySubmission $submission): void {
            if (empty($submission->uuid)) {
                $submission->uuid = (string) Str::uuid();
            }
            if (empty($submission->verification_status)) {
                // Every community submission MUST start as UNVERIFIED
                $submission->verification_status = 'UNVERIFIED';
            }
            if ($submission->received_at === null) {
                $submission->received_at = now('UTC');
            }
        });
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(CommunityReporter::class, 'reporter_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(IncidentCategory::class, 'category_id');
    }

    public function linkedIncident(): BelongsTo
    {
        return $this->belongsTo(Incident::class, 'linked_incident_id');
    }
}
