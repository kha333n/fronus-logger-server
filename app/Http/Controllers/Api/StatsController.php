<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Support\EnergyTotals;
use App\Support\TariffBook;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * GET /api/v1/devices/{name}/stats?range=day|month|year|total&date=Y-m-d
 *
 * Chart-ready energy totals and series:
 *   day   → 5-minute power curve for that day, with the house load split by source
 *   month → one bar per day, year → one bar per month, total → one bar per year
 * Totals and bars carry the energy split, Saved and Wasted (EnergyTotals).
 */
class StatsController extends Controller
{
    public function __invoke(Request $request, Device $device): JsonResponse
    {
        $data = $request->validate([
            'range' => ['required', 'in:day,month,year,total'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $tz = config('fronus.timezone');
        $date = CarbonImmutable::parse($data['date'] ?? 'today', $tz);

        [$from, $to] = match ($data['range']) {
            'day' => [$date->startOfDay(), $date->startOfDay()->addDay()],
            'month' => [$date->startOfMonth(), $date->startOfMonth()->addMonth()],
            'year' => [$date->startOfYear(), $date->startOfYear()->addYear()],
            'total' => [CarbonImmutable::createFromTimestamp(0, $tz), CarbonImmutable::now($tz)->addDay()],
        };
        $days = $device->summaries()->where('period', 'day')
            ->where('period_start', '>=', $from->getTimestamp())->where('period_start', '<', $to->getTimestamp())
            ->orderBy('period_start')->get();

        $energy = new EnergyTotals($device, new TariffBook($device));
        $series = match ($data['range']) {
            'day' => $device->summaries()->where('period', '5min')
                ->where('period_start', '>=', $from->getTimestamp())->where('period_start', '<', $to->getTimestamp())
                ->orderBy('period_start')->get()
                ->map(fn ($s) => [
                    't' => $s->period_start, 'pv_w' => $s->pv_w_avg, 'load_w' => $s->load_w_avg,
                    'grid_w' => $s->grid_w_avg, 'soc' => $s->soc_avg, 'batt_v' => $s->batt_v_avg,
                    'house_sun_w' => $this->avgW($s, 'house_sun_wh'), 'house_batt_w' => $this->avgW($s, 'house_batt_wh'),
                    'house_grid_w' => $this->avgW($s, 'house_grid_wh'),
                    // share of the 5 minutes with grid voltage at the inverter (null: not recorded)
                    'grid_on' => $s->grid_present_seconds === null || $s->covered_seconds <= 0
                        ? null : round(min(1, $s->grid_present_seconds / $s->covered_seconds), 2),
                    'load_est_w' => $this->avgW($s, 'load_estimated_wh'),   // part of the house load that is estimated
                ])->values(),
            'month' => $days->map(fn ($s) => ['t' => $s->period_start, ...$this->bar($energy, collect([$s]))])->values(),
            'year' => $this->bucket($days, 'Y-m', $tz, $energy),
            'total' => $this->bucket($days, 'Y', $tz, $energy),
        };

        return response()->json([
            'range' => $data['range'],
            'timezone' => $tz,
            'from' => $from->getTimestamp(),
            'to' => $to->getTimestamp(),
            'totals' => $energy->totals($days),
            'series' => $series,
        ]);
    }

    /** One bar: energy, the house split, and money. */
    private function bar(EnergyTotals $energy, Collection $rows): array
    {
        $t = $energy->of($rows);

        return [
            ...array_intersect_key($t, array_flip([
                'pv_kwh', 'load_kwh', 'grid_kwh', 'batt_charge_kwh', 'batt_discharge_kwh',
                'house_sun_kwh', 'house_batt_kwh', 'house_grid_kwh', 'saved', 'wasted', 'self_powered_pct',
            ])),
            'savings' => $t['saved'],   // old name, for app builds before 0.3
        ];
    }

    private function bucket(Collection $days, string $format, string $tz, EnergyTotals $energy): Collection
    {
        return $days->groupBy(fn ($s) => CarbonImmutable::createFromTimestamp($s->period_start, $tz)->format($format))
            ->map(fn ($rows) => ['t' => $rows->first()->period_start, ...$this->bar($energy, $rows)])
            ->values();
    }

    /** Average watts over the covered part of a 5-minute summary. */
    private function avgW(object $s, string $key): ?float
    {
        if ($s->{$key} === null || ! $s->covered_seconds) {
            return null;
        }

        return round($s->{$key} * 3600 / $s->covered_seconds, 1);
    }
}
