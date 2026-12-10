<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * GET /api/v1/devices/{name}/stats?range=day|month|year|total&date=Y-m-d
 *
 * Chart-ready energy totals and series:
 *   day   → 5-minute power curve for that day
 *   month → one bar per day, year → one bar per month, total → one bar per year
 */
class StatsController extends Controller
{
    private const ENERGY = ['pv_wh', 'load_wh', 'grid_wh', 'batt_charge_wh', 'batt_discharge_wh'];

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

        $series = match ($data['range']) {
            'day' => $device->summaries()->where('period', '5min')
                ->where('period_start', '>=', $from->getTimestamp())->where('period_start', '<', $to->getTimestamp())
                ->orderBy('period_start')->get()
                ->map(fn ($s) => [
                    't' => $s->period_start, 'pv_w' => $s->pv_w_avg, 'load_w' => $s->load_w_avg,
                    'grid_w' => $s->grid_w_avg, 'soc' => $s->soc_avg, 'batt_v' => $s->batt_v_avg,
                ])->values(),
            'month' => $days->map(fn ($s) => ['t' => $s->period_start, ...$this->kwh(collect([$s]))])->values(),
            'year' => $this->bucket($days, 'Y-m', $tz),
            'total' => $this->bucket($days, 'Y', $tz),
        };

        return response()->json([
            'range' => $data['range'],
            'timezone' => $tz,
            'from' => $from->getTimestamp(),
            'to' => $to->getTimestamp(),
            'totals' => $this->totals($device, $days),
            'series' => $series,
        ]);
    }

    private function kwh(Collection $rows): array
    {
        $out = [];
        foreach (self::ENERGY as $key) {
            $out[str_replace('_wh', '_kwh', $key)] = round($rows->sum($key) / 1000, 3);
        }

        return $out;
    }

    private function bucket(Collection $days, string $format, string $tz): Collection
    {
        return $days->groupBy(fn ($s) => CarbonImmutable::createFromTimestamp($s->period_start, $tz)->format($format))
            ->map(fn ($rows) => ['t' => $rows->first()->period_start, ...$this->kwh($rows)])
            ->values();
    }

    private function totals(Device $device, Collection $days): array
    {
        $kwh = $this->kwh($days);
        $fromSun = max(0, $kwh['load_kwh'] - $kwh['grid_kwh']);   // load not taken from the grid

        return [
            ...$kwh,
            'self_powered_pct' => $kwh['load_kwh'] > 0 ? round($fromSun / $kwh['load_kwh'] * 100, 1) : null,
            'savings' => $device->tariff_per_kwh !== null ? round($fromSun * $device->tariff_per_kwh, 2) : null,
            'currency' => $device->currency,
            'grid_is_estimate' => true,
        ];
    }
}
