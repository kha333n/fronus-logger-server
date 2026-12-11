<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One electricity price, valid from `effective_from` until the next one. */
class Tariff extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $hidden = ['device_id'];

    protected function casts(): array
    {
        return ['rate_per_kwh' => 'float', 'effective_from' => 'integer'];
    }
}
