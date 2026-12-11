<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sample from the logger, roughly every 10 seconds. Field meanings are in
 * docs/API.md of the firmware repository.
 */
class Reading extends Model
{
    public const NUMERIC = [
        'grid_v', 'grid_hz', 'out_v', 'out_hz', 'load_va', 'load_w', 'load_pct', 'bus_v',
        'batt_v', 'batt_chg_a', 'batt_dis_a', 'soc', 'temp_c', 'pv_v', 'pv_a', 'pv_w',
    ];

    public const FLAGS = [
        'load_on', 'charging', 'scc_charging', 'ac_charging', 'warning', 'fault', 'grid_connected',
    ];

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['id', 'device_id'];

    protected $appends = ['grid_w'];

    /** Estimated grid import in watts (see GridEstimate). */
    public function getGridWAttribute(): float
    {
        $loss = $this->relationLoaded('device') ? $this->device->lossW() : 0;

        return \App\Support\GridEstimate::watts(
            $this->mode, $this->load_w, $this->batt_v, $this->batt_chg_a, $this->pv_w,
            $this->grid_v, (bool) $this->grid_connected, $loss,
        );
    }

    protected function casts(): array
    {
        return array_merge(
            ['ts' => 'integer'],
            array_fill_keys(self::NUMERIC, 'float'),
            array_fill_keys(self::FLAGS, 'boolean'),
        );
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
