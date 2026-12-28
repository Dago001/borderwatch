<?php

declare(strict_types=1);

namespace App\Modules\Workflow\Models;

use App\Models\User;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

/**
 * Append-only supervisory review decision record.
 * Historical review decisions cannot be silently modified or deleted.
 */
class ReviewAction extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'incident_id',
        'reviewer_user_id',
        'from_stage_id',
        'to_stage_id',
        'action_code',
        'notes',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (ReviewAction $action): void {
            if (empty($action->uuid)) {
                $action->uuid = (string) Str::uuid();
            }
            if ($action->recorded_at === null) {
                $action->recorded_at = now('UTC');
            }
        });

        static::updating(function (): void {
            throw new LogicException('Historical review decisions are immutable and cannot be modified.');
        });

        static::deleting(function (): void {
            throw new LogicException('Historical review decisions are immutable and cannot be deleted.');
        });
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }

    public function fromStage(): BelongsTo
    {
        return $this->belongsTo(WorkflowStage::class, 'from_stage_id');
    }

    public function toStage(): BelongsTo
    {
        return $this->belongsTo(WorkflowStage::class, 'to_stage_id');
    }
}
