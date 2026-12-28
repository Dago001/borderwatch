<?php

declare(strict_types=1);

namespace App\Modules\Iam\Models;

use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    protected $fillable = [
        'slug',
        'module',
        'description',
    ];
}
