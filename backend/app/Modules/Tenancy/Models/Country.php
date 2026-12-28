<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    protected $fillable = [
        'iso_alpha2',
        'iso_alpha3',
        'name',
        'default_timezone',
        'default_locale',
    ];
}
