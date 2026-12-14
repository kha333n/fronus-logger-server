<?php

namespace App\Support;

use App\Models\Device;
use Illuminate\Support\Collection;

/**
 * Energy totals for a set of summaries, with where the energy came from and
 * went (GridEstimate::flows) and what it was worth:
 *
 *   saved  = house energy that came from the sun, or from the battery in the share
 *            the sun charged it (battery energy charged from the grid was already paid for);
 *   wasted = everything bought from the grid (house, battery charging, own use);
 *
 * The inverter's own use is valued with the current setting for every period
 * (time with grid present x devices.inverter_loss_w), so changing it changes the
 * past consistently. Summaries built before that was stored keep their own value.
 *
 * both valued period by period at the price in force then (TariffBook).
 */
class EnergyTotals
{
    private const ENERGY = [
        'pv_wh', 'load_wh', 'grid_wh', 'batt_charge_wh', 'batt_discharge_wh',
        'house_sun_wh', 'house_batt_wh', 'house_grid_wh', 'sun_batt_wh', 'grid_batt_wh', 'own_use_wh',
        'load_estimated_wh',
    ];

    public function __construct(private Device $device, private TariffBook $book) {}

    /** kWh per energy key, plus self-powered share and money, for one bar or one total. */
    public function of(Collection $rows): array
    {
        $kwh = [];
        foreach (self::ENERGY as $key) {
            $kwh[str_replace('_wh', '_kwh', $key)] = round($rows->sum(fn ($s) => $this->wh($s, $key)) / 1000, 3);
        }
        // Share of the battery's charge that came from the sun, over the whole range.
        $charged = $rows->sum(fn ($s) => ($s->sun_batt_wh ?? 0) + ($s->grid_batt_wh ?? 0));
        $share = $charged > 0 ? $rows->sum(fn ($s) => $s->sun_batt_wh ?? 0) / $charged : 1.0;
        $fromOwn = $rows->sum(fn ($s) => $this->ownWh($s, $share));

        return [
            ...$kwh,
            'battery_solar_share' => round($share, 3),
            'self_powered_pct' => $kwh['load_kwh'] > 0 ? round(min(100, $fromOwn / 10 / $kwh['load_kwh']), 1) : null,
            'saved' => $this->money($rows, fn ($s) => $this->ownWh($s, $share)),
            'wasted' => $this->money($rows, fn ($s) => $this->wh($s, 'grid_wh')),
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

    /** One energy value of a summary; own use and grid with the current own-use setting. */
    private function wh(object $s, string $key): float
    {
        $seconds = $s->grid_present_seconds ?? null;
        if ($seconds !== null && in_array($key, ['own_use_wh', 'grid_wh'], true)) {
            $own = $seconds * $this->device->lossW() / 3600;

            return $key === 'own_use_wh' ? $own : ($s->house_grid_wh ?? 0) + ($s->grid_batt_wh ?? 0) + $own;
        }

        return (float) ($s->{$key} ?? 0);
    }

    /**
     * House energy not bought: from the sun, and from the battery in the share the sun charged it.
     * Summaries built before the split fall back to load - grid.
     */
    private function ownWh(object $s, float $batterySolarShare = 1.0): float
    {
        if ($s->house_sun_wh === null && $s->house_batt_wh === null) {
            return max(0, ($s->load_wh ?? 0) - ($s->grid_wh ?? 0));
        }

        return ($s->house_sun_wh ?? 0) + ($s->house_batt_wh ?? 0) * $batterySolarShare;
    }

    private function money(Collection $rows, callable $wh): ?float
    {
        if ($this->book->isEmpty()) {
            return null;
        }

        return round($rows->sum(fn ($s) => $wh($s) / 1000 * $this->book->rateAt($s->period_start)), 2);
    }
}
