<?php

use App\Models\Device;
use App\Models\Reading;
use App\Models\Summary;
use App\Services\SummaryBuilder;

function seedHour(Device $device, int $start, int $step = 10, array $overrides = []): void
{
    $rows = [];
    for ($ts = $start; $ts < $start + 3600; $ts += $step) {
        $rows[] = ['device_id' => $device->id, ...reading($ts, $overrides)];
    }
    Reading::insert($rows);
}

beforeEach(function () {
    $this->device = Device::create(['name' => 'fronus-inverter']);
    $this->builder = app(SummaryBuilder::class);
    $this->hour = $this->builder->periodStart('hour', time() - 3 * 86400);
});

it('integrates power into energy', function () {
    seedHour($this->device, $this->hour);   // pv 600 W, load 300 W, 51.8 V x 4 A discharge

    $s = $this->builder->build($this->device, 'hour', $this->hour, $this->hour + 3600);

    expect($s->samples)->toBe(360)
        ->and($s->covered_seconds)->toBe(3600)
        ->and($s->pv_wh)->toBe(600.0)
        ->and($s->load_wh)->toBe(300.0)
        ->and($s->batt_discharge_wh)->toBe(207.2)
        ->and($s->battery_mode_seconds)->toBe(3600)
        ->and($s->soc_end)->toBe(50.0);
});

it('does not count energy across a gap in the data', function () {
    Reading::insert([
        ['device_id' => $this->device->id, ...reading($this->hour)],
        ['device_id' => $this->device->id, ...reading($this->hour + 1800)],   // 30 min later
    ]);

    $s = $this->builder->build($this->device, 'hour', $this->hour, $this->hour + 3600);

    // each reading counts for at most max_gap_seconds (120 s)
    expect($s->covered_seconds)->toBe(240)->and($s->pv_wh)->toBe(40.0);
});

it('builds summaries for late uploads and clears the marker', function () {
    seedHour($this->device, $this->hour, 60);
    $this->device->update(['dirty_since' => $this->hour]);

    $this->artisan('fronus:summarize')->assertSuccessful();

    expect(Summary::where('period', '5min')->where('period_start', '>=', $this->hour)->where('period_start', '<', $this->hour + 3600)->count())->toBe(12)
        ->and(Summary::where('period', '5min')->where('period_start', $this->hour)->value('samples'))->toBe(5)
        ->and(Summary::where('period', 'hour')->where('period_start', $this->hour)->exists())->toBeTrue()
        ->and(Summary::where('period', 'day')->where('period_start', $this->builder->periodStart('day', $this->hour))->exists())->toBeTrue()
        ->and($this->device->fresh()->dirty_since)->toBeNull();
});

it('deletes old raw readings only after summarising them', function () {
    $old = $this->builder->periodStart('hour', time() - 40 * 86400);
    seedHour($this->device, $old, 60);
    seedHour($this->device, $this->hour, 60);

    $this->artisan('fronus:prune')->assertSuccessful();

    expect(Reading::where('ts', '<', $old + 3600)->count())->toBe(0)
        ->and(Reading::where('ts', '>=', $this->hour)->count())->toBe(60)
        ->and(Summary::where('period', 'day')->where('period_start', $this->builder->periodStart('day', $old))->value('pv_wh'))->toBe(600.0);
});
