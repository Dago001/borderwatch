<?php

declare(strict_types=1);

namespace App\Modules\Iam\Models;

use App\Models\User;
use App\Modules\Tenancy\Models\OrgNode;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Membership extends Model
{
    protected $fillable = [
        'uuid',
        'user_id',
        'tenant_id',
        'role_id',
        'org_node_id',
        'status',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Membership $membership): void {
            if (empty($membership->uuid)) {
                $membership->uuid = (string) Str::uuid();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function orgNode(): BelongsTo
    {
        return $this->belongsTo(OrgNode::class, 'org_node_id');
    }

    public function hasPermission(string $permissionSlug): bool
    {
        return $this->status === 'active'
            && ($this->expires_at === null || $this->expires_at->isFuture())
            && $this->role !== null
            && $this->role->hasPermission($permissionSlug);
    }
}
