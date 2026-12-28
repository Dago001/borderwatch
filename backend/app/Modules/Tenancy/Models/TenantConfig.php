<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantConfig extends Model
{
    protected $fillable = [
        'tenant_id',
        'theme_key',
        'institution_name',
        'primary_color_hex',
        'default_locale',
        'supported_locales',
        'timezone',
        'terminology',
        'community_policy',
        'emergency_guidance',
        'is_official_government_deployment',
        'pilot_notice',
        'enforce_org_node_scoping',
    ];

    protected function casts(): array
    {
        return [
            'supported_locales' => 'array',
            'terminology' => 'array',
            'community_policy' => 'array',
            'emergency_guidance' => 'array',
            'is_official_government_deployment' => 'boolean',
            'enforce_org_node_scoping' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
