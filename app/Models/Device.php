<?php

namespace App\Models;

use App\Support\InverterSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;

class Device extends Model
{
    protected $fillable = [
        'name', 'model', 'firmware', 'settings', 'warnings_raw', 'dirty_since', 'last_seen_at',
        'network', 'desired_settings', 'settings_rev', 'applied_rev', 'tariff_per_kwh', 'currency',
        'pending_settings', 'settings_applied_at', 'grid_lost_alert_soc', 'inverter_loss_w', 'logger',
    ];

    /** Logger settings the app may change (the grid relay), with their rules. */
    public const LOGGER_SETTINGS = [
        'grid_mode' => ['in:auto,on,off'],
        'grid_on_soc' => ['integer', 'between:5,95'],         // battery reserve: grid only at or below it
        'grid_solar_margin' => ['integer', 'between:0,200'],  // solar this % above the house: grid off even then
        'grid_switch_min' => ['integer', 'between:1,60'],     // minutes between automatic switches
    ];

    /** Every key the logger applies: the relay settings plus the inverter's (InverterSettings). */
    public static function remoteKeys(): array
    {
        return [...array_keys(self::LOGGER_SETTINGS), ...InverterSettings::keys()];
    }

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'network' => 'array',
            'logger' => 'array',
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

    /**
     * Whether the logger's relay really switches the grid into the inverter. A reading with the
     * relay open and grid voltage still present in the last day shows it is not wired in, so a
     * missing grid then is a real outage, not the relay's doing.
     */
    public function relayCutsGrid(): bool
    {
        return Cache::remember("device:{$this->id}:relay-cuts-grid", 600, fn () => ! $this->readings()
            ->where('ts', '>', time() - 86400)
            ->where('grid_connected', false)
            ->where('grid_v', '>', 100)
            ->exists());
    }

    public function markDirty(int $ts): void
    {
        if ($this->dirty_since === null || $ts < $this->dirty_since) {
            $this->dirty_since = $ts;
        }
    }
}
