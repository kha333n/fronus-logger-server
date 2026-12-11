<?php

use App\Models\Device;
use App\Models\Reading;

beforeEach(fn () => $this->t0 = time() - 3600);

it('needs a token', function () {
    $this->postJson('/api/v1/readings', batch([reading($this->t0)]))->assertUnauthorized();
});

it('refuses an app token, which can only read', function () {
    $this->withToken(appToken())->postJson('/api/v1/readings', batch([reading($this->t0)]))->assertForbidden();
});

it('stores readings and device details', function () {
    $this->withToken(deviceToken())
        ->postJson('/api/v1/readings', batch([reading($this->t0), reading($this->t0 + 10)]))
        ->assertCreated()
        ->assertExactJson(['accepted' => 2, 'inserted' => 2, 'skipped' => 0]);

    $device = Device::firstWhere('name', 'fronus-inverter');
    expect($device->model)->toBe('VMII-NXPW5KW')
        ->and($device->firmware)->toBe('0.1.0')
        ->and($device->settings['output_priority'])->toBe(2)
        ->and($device->dirty_since)->toBe($this->t0)
        ->and(Reading::count())->toBe(2)
        ->and(Reading::first()->batt_v)->toBe(51.8)
        ->and(Reading::first()->grid_connected)->toBeTrue();
});

it('ignores readings it already has, so a resend after a lost reply is harmless', function () {
    $token = deviceToken();
    $body = batch([reading($this->t0), reading($this->t0 + 10)]);
    $this->withToken($token)->postJson('/api/v1/readings', $body)->assertCreated();
    $this->withToken($token)->postJson('/api/v1/readings', $body)
        ->assertCreated()
        ->assertJson(['inserted' => 0]);

    expect(Reading::count())->toBe(2);
});

it('skips broken readings instead of rejecting the batch', function () {
    $this->withToken(deviceToken())
        ->postJson('/api/v1/readings', batch([
            reading($this->t0),
            ['ts' => null],
            reading(1262304000),              // 2010: device clock was wrong
            reading(time() + 5 * 86400),      // far future
            reading($this->t0 + 10, ['load_w' => 'abc', 'mode' => 'not-a-letter']),
        ]))
        ->assertCreated()
        ->assertJson(['accepted' => 5, 'inserted' => 2, 'skipped' => 3]);

    $odd = Reading::firstWhere('ts', $this->t0 + 10);
    expect($odd->load_w)->toBeNull()->and($odd->mode)->toBeNull();
});

it('rejects a malformed envelope', function () {
    $this->withToken(deviceToken())->postJson('/api/v1/readings', ['device' => 'bad name!', 'readings' => []])
        ->assertUnprocessable();
});

it('stores bypass zero load as not measured', function () {
    $this->withToken(deviceToken())->postJson('/api/v1/readings', batch([
        reading($this->t0, ['mode' => 'L', 'load_w' => 0, 'load_va' => 0, 'load_pct' => 0, 'out_v' => 236]),
        reading($this->t0 + 10, ['mode' => 'B', 'load_w' => 0, 'load_va' => 0, 'load_pct' => 0, 'out_v' => 230]),
    ]))->assertCreated();

    expect(Reading::firstWhere('ts', $this->t0)->load_w)->toBeNull()          // line mode, bypass: unknown
        ->and(Reading::firstWhere('ts', $this->t0 + 10)->load_w)->toBe(0.0);  // battery mode: a real 0
});
