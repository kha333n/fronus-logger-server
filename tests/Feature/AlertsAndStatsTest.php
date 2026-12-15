<?php

use App\Models\Alert;
use App\Models\Device;
use App\Models\Reading;
use App\Models\Summary;
use App\Services\AlertTracker;
use App\Services\Push;
use App\Services\SummaryBuilder;
use App\Support\GridEstimate;

it('opens and closes alerts from the warning bits', function () {
    $token = deviceToken();
    $bits = str_repeat('0', 32);
    $this->withToken($token)->postJson('/api/v1/readings', [...batch([reading(time() - 20)]), 'warnings_raw' => substr_replace($bits, '1', 12, 1)]);
    expect(Alert::whereNull('ended_at')->pluck('code')->all())->toBe(['battery_low_alarm']);

    $this->withToken($token)->postJson('/api/v1/readings', [...batch([reading(time() - 10)]), 'warnings_raw' => $bits]);
    expect(Alert::whereNull('ended_at')->count())->toBe(0)->and(Alert::count())->toBe(1);

    $this->withToken(appToken())->getJson('/api/v1/devices/fronus-inverter/alerts')
        ->assertJsonPath('alerts.0.title', 'Battery low')->assertJsonPath('alerts.0.active', false);
});

it('flags a logger that stopped sending', function () {
    $device = Device::create(['name' => 'fronus-inverter', 'last_seen_at' => now()->subMinutes(5)]);
    app(AlertTracker::class)->checkOffline(time());
    expect($device->alerts()->where('code', 'logger_offline')->whereNull('ended_at')->exists())->toBeTrue();
});

it('estimates grid import only in line mode', function () {
    expect(GridEstimate::watts('B', 300, 51.8, 0, 0))->toBe(0.0)
        ->and(GridEstimate::watts('L', 300, 52.0, 10, 200))->toBe(620.0);   // 300 load + (520 charge - 200 solar)
});

it('gives day curves and totals with savings', function () {
    $device = Device::create(['name' => 'fronus-inverter', 'tariff_per_kwh' => 50, 'inverter_loss_w' => 0]);
    $builder = app(SummaryBuilder::class);
    $hour = $builder->periodStart('hour', time() - 3 * 86400);
    $rows = [];
    for ($ts = $hour; $ts < $hour + 3600; $ts += 10) {
        $rows[] = ['device_id' => $device->id, ...reading($ts, ['mode' => $ts < $hour + 1800 ? 'L' : 'B', 'batt_chg_a' => 0])];
    }
    Reading::insert($rows);
    $builder->rebuild($device, $hour, $hour + 3599);

    $day = date('Y-m-d', $hour + 5 * 3600);   // local date (UTC+5)
    $json = $this->withToken(appToken())->getJson("/api/v1/devices/fronus-inverter/stats?range=day&date={$day}")
        ->assertOk()->json();

    expect($json['series'])->toHaveCount(12)
        ->and($json['totals']['load_kwh'])->toBe(0.3)
        ->and($json['totals']['grid_kwh'])->toBe(0.15)          // half the hour in line mode at 300 W
        ->and($json['totals']['savings'])->toEqual(7.5)        // (0.3 - 0.15) kWh x 50
        ->and($json['totals']['saved'])->toEqual(7.5)
        ->and($json['totals']['wasted'])->toEqual(7.5)         // 0.15 kWh bought x 50
        ->and($json['totals']['house_grid_kwh'])->toBe(0.15)
        ->and($json['totals']['house_sun_kwh'] + $json['totals']['house_batt_kwh'])->toEqualWithDelta(0.15, 0.001)
        ->and($json['totals']['self_powered_pct'])->toEqual(50)
        ->and($json['series'][0])->toHaveKeys(['house_sun_w', 'house_batt_w', 'house_grid_w', 'grid_on', 'load_est_w'])
        ->and($json['series'][0]['house_grid_w'])->toEqual(300.0);   // first 5 minutes in line mode
});

it('splits every reading into where its energy came from and went', function () {
    // line mode at night: the grid runs the house and charges the battery; plus own use
    expect(GridEstimate::flows('L', 400, 52.0, 10, 0, 0, 230, 100))->toBe([
        'house_sun' => 0.0, 'house_batt' => 0.0, 'house_grid' => 400.0, 'sun_batt' => 0.0, 'grid_batt' => 520.0, 'own_use' => 100.0,
    ]);
    // battery mode in the day: sun first, battery covers the rest; grid present, so own use still counts
    $f = GridEstimate::flows('B', 1000, 52.0, 2, 0, 700, 230, 100);
    expect($f['house_sun'] + $f['house_batt'])->toBe(1000.0)
        ->and($f['house_sun'])->toBe(700.0)
        ->and($f['sun_batt'])->toBe(104.0)
        ->and($f['own_use'])->toBe(100.0);
    // grid cut: nothing bought
    expect(GridEstimate::flows('B', 300, 50.0, 0, 6, 0, 0, 100)['own_use'])->toBe(0.0);
});

it('values each day at the price in force that day', function () {
    $device = Device::create(['name' => 'fronus-inverter']);
    $builder = app(SummaryBuilder::class);
    $day1 = $builder->periodStart('day', time() - 10 * 86400);
    $day2 = $builder->periodEnd('day', $day1);
    foreach ([$day1, $day2] as $day) {
        Summary::create(['device_id' => $device->id, 'period' => 'day', 'period_start' => $day,
            'samples' => 1, 'covered_seconds' => 86400, 'load_wh' => 10000, 'grid_wh' => 0]);
    }
    $token = appToken();
    // 40 from day 1, then 60 from day 2 (back-dated)
    $this->withToken($token)->putJson('/api/v1/devices/fronus-inverter/settings', ['tariff_per_kwh' => 40, 'tariff_from' => date('Y-m-d', $day1 + 5 * 3600)])->assertOk();
    $this->withToken($token)->putJson('/api/v1/devices/fronus-inverter/settings', ['tariff_per_kwh' => 60, 'tariff_from' => date('Y-m-d', $day2 + 5 * 3600)])
        ->assertOk()->assertJsonCount(2, 'tariff_history');

    $month = date('Y-m-d', $day1 + 5 * 3600);
    $json = $this->withToken($token)->getJson('/api/v1/devices/fronus-inverter/stats?range=total')->assertOk()->json();
    expect($json['totals']['savings'])->toEqual(1000.0);   // 10 kWh x 40 + 10 kWh x 60
});

it('alerts on a grid cut only when the battery is low', function () {
    $token = deviceToken();
    $bits = substr_replace(str_repeat('0', 32), '1', 5, 1);   // line_fail
    $this->withToken($token)->postJson('/api/v1/readings', [...batch([reading(time() - 20, ['soc' => 60])]), 'warnings_raw' => $bits]);
    expect(Alert::whereNull('ended_at')->pluck('severity', 'code')->all())->toBe(['line_fail' => 'info']);

    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['grid_lost_alert_soc' => 40])
        ->assertJson(['grid_lost_alert_soc' => 40]);
    $this->withToken($token)->postJson('/api/v1/readings', [...batch([reading(time() - 15, ['soc' => 38, 'pv_w' => 900, 'load_w' => 300])]), 'warnings_raw' => $bits]);
    expect(Alert::where('code', 'grid_lost_low_battery')->exists())->toBeFalse();   // the sun covers the house

    $this->withToken($token)->postJson('/api/v1/readings', [...batch([reading(time() - 10, ['soc' => 38, 'pv_w' => 50, 'load_w' => 300])]), 'warnings_raw' => $bits]);
    expect(Alert::whereNull('ended_at')->where('code', 'grid_lost_low_battery')->value('severity'))->toBe('warning');

    $this->withToken($token)->postJson('/api/v1/readings', [...batch([reading(time() - 5, ['soc' => 38])]), 'warnings_raw' => str_repeat('0', 32)]);
    expect(Alert::whereNull('ended_at')->count())->toBe(0);
});

it('adds the inverter own use to grid import while the grid is connected', function () {
    expect(GridEstimate::watts('L', 300, 52.0, 0, 0, 230, true, 100))->toBe(400.0)     // load + own use
        ->and(GridEstimate::watts('B', 300, 52.0, 0, 0, 230, true, 100))->toBe(100.0)   // battery mode, grid still feeds the inverter
        ->and(GridEstimate::watts('B', 300, 52.0, 0, 0, 0, true, 100))->toBe(0.0)       // grid absent
        ->and(GridEstimate::watts('B', 300, 52.0, 0, 0, 230, false, 100))->toBe(100.0); // relay state ignored: voltage decides

    $device = Device::create(['name' => 'fronus-inverter', 'inverter_loss_w' => 120]);
    $builder = app(SummaryBuilder::class);
    $hour = $builder->periodStart('hour', time() - 3 * 86400);
    $rows = [];
    for ($ts = $hour; $ts < $hour + 3600; $ts += 10) {
        $rows[] = ['device_id' => $device->id, ...reading($ts, ['mode' => 'B', 'grid_v' => 231.0])];
    }
    Reading::insert($rows);
    $s = $builder->build($device, 'hour', $hour, $hour + 3600);
    expect($s->grid_wh)->toBe(120.0);
});

it('warns once per outage while the battery level wobbles or is missing', function () {
    $this->withoutDefer();
    $push = Mockery::mock(Push::class);
    $push->shouldReceive('enabled')->andReturn(true);
    $sent = [];
    $push->shouldReceive('alertOpened')->andReturnUsing(function ($alert) use (&$sent) {
        $sent[] = $alert->code;
    });
    app()->instance(Push::class, $push);
    $tracker = app(AlertTracker::class);
    $device = Device::create(['name' => 'fronus-inverter', 'grid_lost_alert_soc' => 20]);
    $lineFail = substr_replace(str_repeat('0', 36), '1', 5, 1);
    $t = 1_800_000_000;

    $tracker->syncWarnings($device, $lineFail, $t, 25);          // grid lost, battery fine
    $tracker->syncWarnings($device, $lineFail, $t += 60, 20, pvW: 0, loadW: 300);    // at the threshold, no sun: warn
    $tracker->syncWarnings($device, $lineFail, $t += 10, null);  // a reading without a battery level
    $tracker->syncWarnings($device, $lineFail, $t += 10, 21);    // wobbles just above: still low
    $tracker->syncWarnings($device, $lineFail, $t += 10, 19);
    expect($device->alerts()->where('code', 'grid_lost_low_battery')->count())->toBe(1)
        ->and($device->alerts()->where('code', 'grid_lost_low_battery')->whereNull('ended_at')->exists())->toBeTrue();

    $tracker->syncWarnings($device, $lineFail, $t += 600, 26);   // solar lifted it well above: clears
    $tracker->syncWarnings($device, $lineFail, $t += 3600, 20, pvW: 0, loadW: 300);  // low again, same outage: no second push
    expect($device->alerts()->where('code', 'grid_lost_low_battery')->count())->toBe(2);

    $tracker->syncWarnings($device, str_repeat('0', 36), $t += 60, 20);   // grid back
    expect($device->alerts()->whereNull('ended_at')->count())->toBe(0);
    expect(array_count_values($sent)['grid_lost_low_battery'])->toBe(1);   // one battery warning for the whole outage
});

it('continues an alert that flickers off for a moment', function () {
    $tracker = app(AlertTracker::class);
    $device = Device::create(['name' => 'fronus-inverter']);
    $lineFail = substr_replace(str_repeat('0', 36), '1', 5, 1);
    $t = 1_800_000_000;
    $tracker->syncWarnings($device, $lineFail, $t, 50);
    $tracker->syncWarnings($device, str_repeat('0', 36), $t += 10, 50);
    $tracker->syncWarnings($device, $lineFail, $t += 10, 50);    // back 10 s later: the same outage
    expect($device->alerts()->count())->toBe(1)->and($device->alerts()->first()->ended_at)->toBeNull();

    $tracker->syncWarnings($device, str_repeat('0', 36), $t += 10, 50);
    $tracker->syncWarnings($device, $lineFail, $t += 1800, 50);  // half an hour later: a new outage
    expect($device->alerts()->count())->toBe(2);
});

it('does not list the night-time no-solar flag', function () {
    $token = deviceToken();
    $this->withToken($token)->postJson('/api/v1/readings', [...batch([reading(time() - 20)]), 'warnings_raw' => '1'.str_repeat('0', 35)]);
    expect(Alert::count())->toBe(0);
    Alert::create(['device_id' => Device::first()->id, 'code' => 'power_loss', 'severity' => 'info', 'started_at' => time() - 100]);
    $this->withToken(appToken())->getJson('/api/v1/devices/fronus-inverter/alerts')->assertJsonCount(0, 'alerts');
});

it('counts grid-mode zero load as the small load the inverter cannot measure', function () {
    $device = Device::create(['name' => 'fronus-inverter', 'inverter_loss_w' => 0]);
    $builder = app(SummaryBuilder::class);
    $hour = $builder->periodStart('hour', time() - 3 * 86400);
    $rows = [];
    for ($ts = $hour; $ts < $hour + 3600; $ts += 10) {
        $failed = $ts === $hour + 600;   // one failed inverter read: no values at all
        $rows[] = ['device_id' => $device->id, ...reading($ts, [
            'mode' => 'L', 'load_w' => $ts < $hour + 1800 ? 0 : 300, 'out_v' => 230, 'grid_v' => 230,
            'batt_chg_a' => 0, 'pv_w' => 0,
            ...($failed ? ['load_w' => null, 'batt_v' => null, 'pv_w' => null, 'soc' => null] : []),
        ])];
    }
    Reading::insert($rows);
    $builder->rebuild($device, $hour, $hour + 3599);
    $s = Summary::where('period', 'hour')->first();

    // half an hour at the 100 W estimate + half an hour at 300 W
    expect($s->load_wh)->toEqualWithDelta(200, 0.5)
        ->and($s->load_estimated_wh)->toEqualWithDelta(50, 0.5)
        ->and($s->house_grid_wh)->toEqualWithDelta(200, 0.5)
        ->and($s->grid_present_seconds)->toBe(3600);
});

it('values own use with the current setting and counts only sun-charged battery as saved', function () {
    $device = Device::create(['name' => 'fronus-inverter', 'inverter_loss_w' => 10, 'tariff_per_kwh' => 50]);
    $device->tariffs()->create(['rate_per_kwh' => 50, 'currency' => 'PKR', 'effective_from' => 0]);
    $day = app(SummaryBuilder::class)->periodStart('day', time() - 5 * 86400);
    Summary::create(['device_id' => $device->id, 'period' => 'day', 'period_start' => $day,
        'samples' => 1, 'covered_seconds' => 86400, 'load_wh' => 4000, 'house_sun_wh' => 1000, 'house_batt_wh' => 2000,
        'house_grid_wh' => 1000, 'sun_batt_wh' => 3000, 'grid_batt_wh' => 1000, 'own_use_wh' => 3360, 'grid_wh' => 5360,
        'grid_present_seconds' => 86400]);
    $get = fn () => $this->withToken(appToken())->getJson('/api/v1/devices/fronus-inverter/stats?range=month&date='.date('Y-m-d', $day + 5 * 3600))->json('totals');

    $t = $get();
    expect($t['own_use_kwh'])->toEqual(0.24)                  // 24 h x 10 W, not the 140 W stored
        ->and($t['grid_kwh'])->toEqual(2.24)                  // house 1 + battery 1 + own use 0.24
        ->and($t['battery_solar_share'])->toEqual(0.75)
        ->and($t['saved'])->toEqual(125.0);                   // (1 sun + 2 battery x 0.75) kWh x 50

    $device->update(['inverter_loss_w' => 50]);
    expect($get()['own_use_kwh'])->toEqual(1.2);              // the setting applies to the past too
});

it('does not call its own relay cut a lost grid, once the relay is wired in', function () {
    $tracker = app(AlertTracker::class);
    $device = Device::create(['name' => 'fronus-inverter']);
    $lineFail = substr_replace(str_repeat('0', 36), '1', 5, 1);
    $t = time();
    // relay open and no voltage: it is wired in and cutting the grid
    Reading::insert(['device_id' => $device->id, ...reading($t - 20, ['grid_v' => 0, 'grid_connected' => false])]);
    $tracker->syncWarnings($device, $lineFail, $t, 60, false);
    expect($device->alerts()->count())->toBe(0);

    $tracker->syncWarnings($device, $lineFail, $t + 10, 60, true);   // relay closed and still no grid: a real outage
    expect($device->alerts()->where('code', 'line_fail')->whereNull('ended_at')->exists())->toBeTrue();
});

it('treats a missing grid as an outage while the relay is not wired in', function () {
    $tracker = app(AlertTracker::class);
    $device = Device::create(['name' => 'fronus-inverter']);
    $lineFail = substr_replace(str_repeat('0', 36), '1', 5, 1);
    $t = time();
    // earlier: relay open yet grid voltage present, so the relay is not in the grid line
    Reading::insert(['device_id' => $device->id, ...reading($t - 600, ['grid_v' => 231, 'grid_connected' => false])]);
    $tracker->syncWarnings($device, $lineFail, $t, 60, false);
    expect($device->alerts()->where('code', 'line_fail')->whereNull('ended_at')->exists())->toBeTrue();

    $this->withToken(appToken())->getJson('/api/v1/devices/fronus-inverter')->assertJsonPath('relay_cuts_grid', false);
});

it('only warns about an outage when the battery is low and the sun is not keeping up', function () {
    $this->withoutDefer();
    $push = Mockery::mock(Push::class);
    $push->shouldReceive('enabled')->andReturn(true);
    $sent = [];
    $push->shouldReceive('alertOpened')->andReturnUsing(function ($alert, $detail = null) use (&$sent) {
        $sent[] = [$alert->code, $detail];
    });
    app()->instance(Push::class, $push);
    $tracker = app(AlertTracker::class);
    $device = Device::create(['name' => 'fronus-inverter', 'grid_lost_alert_soc' => 20]);
    $lineFail = substr_replace(str_repeat('0', 36), '1', 5, 1);
    $t = 1_800_000_000;

    $tracker->syncWarnings($device, $lineFail, $t, 60, pvW: 0, loadW: 300);          // battery fine: just a grid outage
    $tracker->syncWarnings($device, $lineFail, $t += 10, 15, pvW: 900, loadW: 300);  // low, but the sun covers the house
    $tracker->syncWarnings($device, $lineFail, $t += 10, 15, pvW: null, loadW: null); // failed read: no change
    expect($device->alerts()->where('code', 'grid_lost_low_battery')->exists())->toBeFalse();

    $tracker->syncWarnings($device, $lineFail, $t += 10, 15, pvW: 120, loadW: 300);  // sun below the house: warn
    expect($device->alerts()->where('code', 'grid_lost_low_battery')->whereNull('ended_at')->exists())->toBeTrue()
        ->and($sent)->toContain(['grid_lost_low_battery', 'Battery 15%, solar 120 W, house using 300 W.']);
});
