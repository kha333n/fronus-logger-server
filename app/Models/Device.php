<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Device extends Model
{
    protected $fillable = [
        'name', 'model', 'firmware', 'settings', 'warnings_raw', 'dirty_since', 'last_seen_at',
        'network', 'desired_settings', 'settings_rev', 'applied_rev', 'tariff_per_kwh', 'currency',
        'pending_settings', 'settings_applied_at', 'grid_lost_alert_soc', 'inverter_loss_w',
    ];

    /** Settings the app may change and the logger applies, with their rules. */
    public const REMOTE_SETTINGS = [
        'grid_mode' => ['in:auto,on,off'],
        'grid_on_soc' => ['integer', 'between:5,95'],
        'grid_off_soc' => ['integer', 'between:10,100'],
        'output_priority' => ['integer', 'in:0,1,2'],      // 0 utility first, 1 solar first, 2 SBU
        'charger_priority' => ['integer', 'in:0,1,2,3'],   // 0 utility, 1 solar, 2 solar+utility, 3 solar only
    ];

    /** Settings stored in the inverter itself: the logger only learns their new value on its next QPIRI poll. */
    public const INVERTER_SETTINGS = ['output_priority', 'charger_priority'];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'network' => 'array',
            'desired_settings' => 'array',
            'pending_settings' => 'array',
            'settings_applied_at' => 'datetime',
            'grid_lost_alert_soc' => 'integer',
            'inverter_loss_w' => 'integer',
            'settings_rev' => 'integer',
            'applied_rev' => 'integer',
            'tariff_per_kwh' => 'float',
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

    public function tariffs(): HasMany
    {
        return $this->hasMany(Tariff::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    public function summaries(): HasMany
    {
        return $this->hasMany(Summary::class);
    }

    /** Remember the oldest reading that summaries have not yet included. */
    /** The inverter's own draw from the grid, in watts. */
    public function lossW(): int
    {
        return $this->inverter_loss_w ?? 100;
    }

    public function markDirty(int $ts): void
    {
        if ($this->dirty_since === null || $ts < $this->dirty_since) {
            $this->dirty_since = $ts;
        }
    }
}
