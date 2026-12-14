<?php

namespace App\Models;

use App\Support\Warnings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alert extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['device_id'];

    protected $appends = ['title', 'active'];

    protected function casts(): array
    {
        return ['started_at' => 'integer', 'ended_at' => 'integer'];
    }

    public function getTitleAttribute(): string
    {
        return Warnings::title($this->code);
    }

    public function getActiveAttribute(): bool
    {
        return $this->ended_at === null;
    }

    /** Alerts the app lists: everything except bits that are not alerts on this inverter. */
    public function scopeShown(Builder $query): void
    {
        $query->whereNotIn('code', Warnings::IGNORED);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
