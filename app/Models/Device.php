<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Device extends Model
{
    protected $fillable = ['name', 'model', 'firmware', 'settings', 'warnings_raw', 'dirty_since', 'last_seen_at'];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'dirty_since' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }

    public function readings(): HasMany
    {
        return $this->hasMany(Reading::class);
    }

    public function latestReading(): HasOne
    {
        return $this->hasOne(Reading::class)->ofMany('ts', 'max');
    }

    public function summaries(): HasMany
    {
        return $this->hasMany(Summary::class);
    }

    /** Remember the oldest reading that summaries have not yet included. */
    public function markDirty(int $ts): void
    {
        if ($this->dirty_since === null || $ts < $this->dirty_since) {
            $this->dirty_since = $ts;
        }
    }
}
