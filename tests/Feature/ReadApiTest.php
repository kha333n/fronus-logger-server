<?php

use App\Models\Device;
use App\Models\Reading;

beforeEach(function () {
    $this->device = Device::create(['name' => 'fronus-inverter', 'model' => 'VMII-NXPW5KW']);
    $this->t0 = time() - 1800;
    Reading::insert(array_map(
        fn ($i) => ['device_id' => $this->device->id, ...reading($this->t0 + $i * 10, ['soc' => 40 + $i])],
        range(0, 9),
    ));
    $this->token = appToken();
});

it('lists devices with their latest reading', function () {
    $this->withToken($this->token)->getJson('/api/v1/devices')
        ->assertOk()
        ->assertJsonPath('devices.0.name', 'fronus-inverter')
        ->assertJsonPath('devices.0.latest.ts', $this->t0 + 90)
        ->assertJsonPath('devices.0.latest.soc', 49);
});

it('pages through raw readings', function () {
    $page = $this->withToken($this->token)
        ->getJson("/api/v1/devices/fronus-inverter/readings?from={$this->t0}&limit=4")
        ->assertOk()
        ->assertJsonCount(4, 'readings');

    expect($page->json('next_from'))->toBe($this->t0 + 31);
});

it('returns summaries', function () {
    $this->artisan('fronus:summarize', ['--from' => date('Y-m-d', $this->t0 - 86400)])->assertSuccessful();

    $this->withToken($this->token)->getJson('/api/v1/devices/fronus-inverter/summaries?period=hour')
        ->assertOk()
        ->assertJsonPath('summaries.0.samples', 10);
});

it('404s an unknown device', function () {
    $this->withToken($this->token)->getJson('/api/v1/devices/nope')->assertNotFound();
});
