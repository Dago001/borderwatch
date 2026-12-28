<?php

declare(strict_types=1);

namespace App\Modules\Incidents\Models;

use App\Models\User;
use App\Modules\Tenancy\Models\OrgNode;
use App\Modules\Tenancy\Scopes\TenantScope;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\Workflow\Models\ReviewAction;
use App\Modules\Workflow\Models\WorkflowStage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Incident extends Model
{
    protected $fillable = [
        'uuid',
        'tenant_id',
        'reference_number',
        'client_record_id',
        'category_id',
        'reporting_org_node_id',
        'reporting_user_id',
        'current_stage_id',
        'assigned_reviewer_id',
        'title',
        'description',
        'initial_assessment',
        'country_code',
        'administrative_region',
        'border_area',
        'location_description',
        'occurred_at',
        'reported_at',
        'received_at',
        'version',
        'is_draft',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'reported_at' => 'datetime',
            'received_at' => 'datetime',
            'is_draft' => 'boolean',
            'version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (Incident $incident): void {
            if (empty($incident->uuid)) {
                $incident->uuid = (string) Str::uuid();
            }
            $context = app(TenantContext::class);
            if ($context->hasTenant()) {
                $incident->tenant_id = $context->tenantId();
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(IncidentCategory::class, 'category_id');
    }

    public function currentStage(): BelongsTo
    {
        return $this->belongsTo(WorkflowStage::class, 'current_stage_id');
    }

    public function reportingUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporting_user_id');
    }

    public function reportingOrgNode(): BelongsTo
    {
        return $this->belongsTo(OrgNode::class, 'reporting_org_node_id');
    }

    public function location(): HasOne
    {
        return $this->hasOne(IncidentLocation::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(IncidentRevision::class)->orderBy('version');
    }

    public function reviewActions(): HasMany
    {
        return $this->hasMany(ReviewAction::class)->orderBy('recorded_at');
    }
}
