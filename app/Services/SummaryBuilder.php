<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Summary;
use Carbon\CarbonImmutable;

/**
 * Builds 5-minute, hourly and daily summaries from raw readings. The 5-minute
 * rows are averaged readings that stand in for the raw data once it is pruned.
 *
 * Each reading stands for the time until the next one, capped at
 * fronus.max_gap_seconds, so a gap in the data adds no energy. Averages are
 * weighted by that time too.
 */
class SummaryBuilder
{
    /** Rebuild every hour and day touching [$from, now] for one device. */
    public function rebuild(Device $device, int $from, ?int $until = null): int
    {
        $until ??= time();
        $count = 0;
        foreach (['5min', 'hour', 'day'] as $period) {
            $start = $this->periodStart($period, $from);
            while ($start <= $until) {
                $end = $this->periodEnd($period, $start);
                if ($this->build($device, $period, $start, $end)) {
                    $count++;
                }
                $start = $end;
            }
        }

        return $count;
    }

    public function build(Device $device, string $period, int $start, int $end): ?Summary
    {
        $readings = $device->readings()
            ->where('ts', '>=', $start)->where('ts', '<', $end)
            ->orderBy('ts')
            ->get(['ts', 'pv_w', 'load_w', 'batt_v', 'batt_chg_a', 'batt_dis_a', 'soc', 'grid_v', 'out_v', 'temp_c', 'mode', 'grid_connected']);

        if ($readings->isEmpty()) {
            return null;
        }

        $maxGap = config('fronus.max_gap_seconds');
        $next = $device->readings()->where('ts', '>=', $end)->min('ts');
        $limit = min($end, time());

        $acc = new SummaryAccumulator($device->lossW(), config('fronus.unmeasured_load_w'));
        $lastFull = null;
        $last = $readings->count() - 1;
        $prevGap = null;
        foreach ($readings as $i => $r) {
            $nextTs = $i < $last ? $readings[$i + 1]->ts : $next;
            $gap = $nextTs === null ? null : $nextTs - $r->ts;
            // A reading counts until the next one. If data stops or a gap follows,
            // it counts for the usual sampling interval (the previous gap) instead.
            $dt = ($gap !== null && $gap <= $maxGap) ? $gap : min($prevGap ?? $maxGap, $maxGap);
            $dt = max(0, min($dt, $limit - $r->ts));
            // A failed inverter read (no load, battery or solar values) stands for the
            // reading before it rather than for 0 W.
            $failed = $r->load_w === null && $r->batt_v === null && $r->pv_w === null;
            if ($failed && $lastFull !== null && $r->ts - $lastFull->ts <= $maxGap) {
                $acc->add($lastFull, $dt);
            } else {
                $acc->add($r, $dt);
                $lastFull = $failed ? $lastFull : $r;
            }
            if ($gap !== null && $gap <= $maxGap) {
                $prevGap = $gap;
            }
        }

        return Summary::updateOrCreate(
            ['device_id' => $device->id, 'period' => $period, 'period_start' => $start],
            $acc->values(),
        );
    }

    public function periodStart(string $period, int $ts): int
    {
        $t = CarbonImmutable::createFromTimestamp($ts, config('fronus.timezone'));

        return (match ($period) {
            'day' => $t->startOfDay(),
            'hour' => $t->startOfHour(),
            '5min' => $t->startOfHour()->addMinutes(intdiv($t->minute, 5) * 5),
        })->getTimestamp();
    }

    public function periodEnd(string $period, int $start): int
    {
        $t = CarbonImmutable::createFromTimestamp($start, config('fronus.timezone'));

        return (match ($period) {
            'day' => $t->addDay(),
            'hour' => $t->addHour(),
            '5min' => $t->addMinutes(5),
        })->getTimestamp();
    }
}
