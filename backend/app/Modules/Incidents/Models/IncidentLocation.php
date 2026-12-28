<?php

declare(strict_types=1);

namespace App\Modules\Incidents\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncidentLocation extends Model
{
    protected $fillable = [
        'tenant_id',
        'incident_id',
        'latitude',
        'longitude',
        'coordinates',
        'accuracy_meters',
        'precision_level',
    ];

    protected $hidden = ['coordinates'];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_meters' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }
}
