<?php

declare(strict_types=1);

namespace App\Modules\Sync\Models;

use Illuminate\Database\Eloquent\Model;

class SyncIdempotencyKey extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'idempotency_key',
        'endpoint',
        'request_hash',
        'response_status',
        'response_body',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'response_body' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
