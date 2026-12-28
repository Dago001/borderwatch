<?php

declare(strict_types=1);

namespace App\Modules\Community\Models;

use App\Modules\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CommunityReporter extends Model
{
    protected $fillable = [
        'uuid',
        'tenant_id',
        'user_id',
        'reporting_mode',
        'contact_name_encrypted',
        'contact_phone_encrypted',
        'contact_email_encrypted',
        'preferred_language',
    ];

    protected $hidden = [
        'contact_name_encrypted',
        'contact_phone_encrypted',
        'contact_email_encrypted',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (CommunityReporter $reporter): void {
            if (empty($reporter->uuid)) {
                $reporter->uuid = (string) Str::uuid();
            }
        });
    }
}
