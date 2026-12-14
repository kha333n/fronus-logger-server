<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hourly or daily totals and ranges, built from readings by SummaryBuilder. */
class Summary extends Model
{
    public const VALUES = [
        'pv_wh', 'load_wh', 'batt_charge_wh', 'batt_discharge_wh',
        'pv_w_max', 'pv_w_avg', 'load_w_max', 'load_w_avg', 'grid_wh', 'grid_w_avg',
        'soc_min', 'soc_max', 'soc_avg', 'soc_end', 'batt_v_min', 'batt_v_max', 'batt_v_avg',
        'grid_v_min', 'grid_v_max', 'grid_v_avg', 'temp_c_max',
        'battery_mode_seconds', 'line_mode_seconds', 'grid_relay_off_seconds',
        'house_sun_wh', 'house_batt_wh', 'house_grid_wh', 'sun_batt_wh', 'grid_batt_wh', 'own_use_wh',
        'load_estimated_wh', 'grid_present_seconds',
    ];

    protected $guarded = [];

    protected $hidden = ['id', 'device_id', 'created_at'];

    protected function casts(): array
    {
        return array_merge(
            ['period_start' => 'integer', 'samples' => 'integer', 'covered_seconds' => 'integer'],
            array_fill_keys(self::VALUES, 'float'),
            array_fill_keys(['battery_mode_seconds', 'line_mode_seconds', 'grid_relay_off_seconds', 'grid_present_seconds'], 'integer'),
        );
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
