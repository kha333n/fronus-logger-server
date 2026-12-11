<?php

namespace App\Support;

use App\Models\Device;
use Illuminate\Support\Collection;

/**
 * Energy totals for a set of summaries, with where the energy came from and
 * went (GridEstimate::flows) and what it was worth:
 *
 *   saved  = house energy that came from the sun or the battery, i.e. not bought;
 *   wasted = everything bought from the grid (house, battery charging, own use);
 *
 * both valued period by period at the price in force then (TariffBook).
 */
class EnergyTotals
{
    private const ENERGY = [
        'pv_wh', 'load_wh', 'grid_wh', 'batt_charge_wh', 'batt_discharge_wh',
        'house_sun_wh', 'house_batt_wh', 'house_grid_wh', 'sun_batt_wh', 'grid_batt_wh', 'own_use_wh',
    ];

    public function __construct(private Device $device, private TariffBook $book) {}

    /** kWh per energy key, plus self-powered share and money, for one bar or one total. */
    public function of(Collection $rows): array
    {
        $kwh = [];
        foreach (self::ENERGY as $key) {
            $kwh[str_replace('_wh', '_kwh', $key)] = round($rows->sum(fn ($s) => $s->{$key} ?? 0) / 1000, 3);
        }
        $fromOwn = $rows->sum(fn ($s) => $this->ownWh($s));

        return [
            ...$kwh,
            'self_powered_pct' => $kwh['load_kwh'] > 0 ? round(min(100, $fromOwn / 10 / $kwh['load_kwh']), 1) : null,
            'saved' => $this->money($rows, fn ($s) => $this->ownWh($s)),
            'wasted' => $this->money($rows, fn ($s) => $s->grid_wh ?? 0),
        ];
    }

    /** Totals for a whole range, with the balance's losses and the price now. */
    public function totals(Collection $rows): array
    {
        $t = $this->of($rows);
        $in = $t['pv_kwh'] + $t['grid_kwh'] + $t['batt_discharge_kwh'];
        $out = $t['load_kwh'] + $t['batt_charge_kwh'];

        return [
            ...$t,
            'losses_kwh' => round(max(0, $in - $out), 3),   // conversion losses, including own use
            'savings' => $t['saved'],                          // old name, for app builds before 0.3
            'currency' => $this->device->currency,
            'price_now' => $this->book->isEmpty() ? null : $this->book->rateAt(time()),
            'grid_is_estimate' => true,
        ];
    }

    /** House energy from the sun and the battery. Summaries built before the split fall back to load - grid. */
    private function ownWh(object $s): float
    {
        if ($s->house_sun_wh === null && $s->house_batt_wh === null) {
            return max(0, ($s->load_wh ?? 0) - ($s->grid_wh ?? 0));
        }

        return ($s->house_sun_wh ?? 0) + ($s->house_batt_wh ?? 0);
    }

    private function money(Collection $rows, callable $wh): ?float
    {
        if ($this->book->isEmpty()) {
            return null;
        }

        return round($rows->sum(fn ($s) => $wh($s) / 1000 * $this->book->rateAt($s->period_start)), 2);
    }
}
