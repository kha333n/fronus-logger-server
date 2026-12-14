<?php

namespace App\Services;

use App\Models\Reading;
use App\Support\GridEstimate;

/** Running totals for one summary period. */
class SummaryAccumulator
{
    /** @param int $unmeasuredLoadW counted for a line-mode reading of 0 W (see config fronus.unmeasured_load_w) */
    public function __construct(private int $lossW = 0, private int $unmeasuredLoadW = 0) {}

    private int $gridPresentSeconds = 0;

    private int $samples = 0;

    private int $covered = 0;

    /** @var array<string, float> */
    private array $energyWh = [
        'pv_wh' => 0.0, 'load_wh' => 0.0, 'grid_wh' => 0.0, 'batt_charge_wh' => 0.0, 'batt_discharge_wh' => 0.0,
        'house_sun_wh' => 0.0, 'house_batt_wh' => 0.0, 'house_grid_wh' => 0.0,
        'sun_batt_wh' => 0.0, 'grid_batt_wh' => 0.0, 'own_use_wh' => 0.0, 'load_estimated_wh' => 0.0,
    ];

    /** @var array<string, array{sum: float, seconds: int}> time-weighted averages */
    private array $avg = [];

    /** @var array<string, float> */
    private array $min = [];

    /** @var array<string, float> */
    private array $max = [];

    private ?float $socEnd = null;

    private int $batterySeconds = 0;

    private int $lineSeconds = 0;

    private int $relayOffSeconds = 0;

    public function add(Reading $r, int $dt): void
    {
        $this->samples++;
        $this->covered += $dt;
        $hours = $dt / 3600;

        // On grid the inverter reads small loads as 0 W with its output live: count the estimate.
        $load = $r->load_w;
        if ($r->mode === 'L' && $load !== null && $load <= 0 && ($r->out_v ?? 0) > 100 && $this->unmeasuredLoadW > 0) {
            $load = (float) $this->unmeasuredLoadW;
            $this->energyWh['load_estimated_wh'] += $load * $hours;
        }
        if (($r->grid_v ?? 0) > 100) {
            $this->gridPresentSeconds += $dt;
        }

        $this->energyWh['pv_wh'] += ($r->pv_w ?? 0) * $hours;
        $this->energyWh['load_wh'] += ($load ?? 0) * $hours;
        $flows = GridEstimate::flows($r->mode, $load, $r->batt_v, $r->batt_chg_a, $r->batt_dis_a, $r->pv_w, $r->grid_v, $this->lossW);
        foreach ($flows as $key => $watts) {
            $this->energyWh[$key.'_wh'] += $watts * $hours;
        }
        $gridW = $flows['house_grid'] + $flows['grid_batt'] + $flows['own_use'];
        $this->energyWh['grid_wh'] += $gridW * $hours;
        $this->average('grid_w', $gridW, $dt);
        if ($r->batt_v !== null) {
            $this->energyWh['batt_charge_wh'] += $r->batt_v * ($r->batt_chg_a ?? 0) * $hours;
            $this->energyWh['batt_discharge_wh'] += $r->batt_v * ($r->batt_dis_a ?? 0) * $hours;
        }

        foreach (['pv_w', 'soc', 'grid_v', 'batt_v'] as $key) {
            $this->average($key, $r->{$key}, $dt);
        }
        $this->average('load_w', $load, $dt);
        foreach (['pv_w', 'load_w', 'soc', 'batt_v', 'grid_v', 'temp_c'] as $key) {
            $this->range($key, $r->{$key});
        }
        if ($r->soc !== null) {
            $this->socEnd = $r->soc;
        }

        match ($r->mode) {
            'B' => $this->batterySeconds += $dt,
            'L' => $this->lineSeconds += $dt,
            default => null,
        };
        if (! $r->grid_connected) {
            $this->relayOffSeconds += $dt;
        }
    }

    public function values(): array
    {
        return [
            'samples' => $this->samples,
            'covered_seconds' => $this->covered,
            ...array_map(fn ($wh) => round($wh, 2), $this->energyWh),
            'pv_w_max' => $this->max['pv_w'] ?? null,
            'pv_w_avg' => $this->mean('pv_w'),
            'load_w_max' => $this->max['load_w'] ?? null,
            'load_w_avg' => $this->mean('load_w'),
            'grid_w_avg' => $this->mean('grid_w'),
            'soc_min' => $this->min['soc'] ?? null,
            'soc_max' => $this->max['soc'] ?? null,
            'soc_avg' => $this->mean('soc'),
            'soc_end' => $this->socEnd,
            'batt_v_min' => $this->min['batt_v'] ?? null,
            'batt_v_max' => $this->max['batt_v'] ?? null,
            'batt_v_avg' => $this->mean('batt_v'),
            'grid_v_min' => $this->min['grid_v'] ?? null,
            'grid_v_max' => $this->max['grid_v'] ?? null,
            'grid_v_avg' => $this->mean('grid_v'),
            'temp_c_max' => $this->max['temp_c'] ?? null,
            'battery_mode_seconds' => $this->batterySeconds,
            'line_mode_seconds' => $this->lineSeconds,
            'grid_relay_off_seconds' => $this->relayOffSeconds,
            'grid_present_seconds' => $this->gridPresentSeconds,
        ];
    }

    private function average(string $key, ?float $value, int $dt): void
    {
        if ($value === null || $dt === 0) {
            return;
        }
        $this->avg[$key] ??= ['sum' => 0.0, 'seconds' => 0];
        $this->avg[$key]['sum'] += $value * $dt;
        $this->avg[$key]['seconds'] += $dt;
    }

    private function mean(string $key): ?float
    {
        $a = $this->avg[$key] ?? null;

        return $a && $a['seconds'] > 0 ? round($a['sum'] / $a['seconds'], 2) : null;
    }

    private function range(string $key, ?float $value): void
    {
        if ($value === null) {
            return;
        }
        $this->min[$key] = isset($this->min[$key]) ? min($this->min[$key], $value) : $value;
        $this->max[$key] = isset($this->max[$key]) ? max($this->max[$key], $value) : $value;
    }
}
