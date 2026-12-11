<?php

use App\Models\Device;

function upload(string $token, array $extra = []): \Illuminate\Testing\TestResponse
{
    $body = array_merge(batch([reading(time() - 30)]), $extra);

    return test()->withToken($token)->postJson('/api/v1/readings', $body);
}

it('sends app changes to the logger until it confirms them', function () {
    $device = deviceToken();
    upload($device, ['settings_rev' => 0])->assertJsonMissingPath('settings');

    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', [
        'grid_mode' => 'auto', 'grid_on_soc' => 25, 'grid_off_soc' => 70, 'output_priority' => 1,
    ])->assertOk()->assertJson(['pending' => true, 'settings_rev' => 1]);

    upload($device, ['settings_rev' => 0])
        ->assertJsonPath('settings_rev', 1)
        ->assertJsonPath('settings.grid_mode', 'auto')
        ->assertJsonPath('settings.grid_off_soc', 70);

    // logger applied it and reports rev 1 with the new values
    upload($device, ['settings_rev' => 1, 'settings' => ['grid_mode' => 'auto', 'grid_on_soc' => 25, 'grid_off_soc' => 70, 'output_priority' => 1]])
        ->assertJsonMissingPath('settings');
    $this->withToken(appToken())->getJson('/api/v1/devices/fronus-inverter/settings')->assertJson(['pending' => false]);
});

it('adopts changes made on the logger page', function () {
    $device = deviceToken();
    upload($device, ['settings_rev' => 0, 'settings' => ['grid_mode' => 'off', 'grid_on_soc' => 30, 'grid_off_soc' => 80]]);

    expect(Device::first()->desired_settings['grid_mode'])->toBe('off');
});

it('rejects max at or below min', function () {
    upload(deviceToken());
    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['grid_on_soc' => 60, 'grid_off_soc' => 50])
        ->assertUnprocessable();
});

it('stores the tariff without bothering the logger', function () {
    upload(deviceToken());
    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['tariff_per_kwh' => 62.5])
        ->assertOk()->assertJson(['tariff_per_kwh' => 62.5, 'pending' => false]);
});

it('needs the write ability to change settings', function () {
    upload(deviceToken());
    $readOnly = owner()->createToken('ro', ['read'])->plainTextToken;
    $this->withToken($readOnly)->putJson('/api/v1/devices/fronus-inverter/settings', ['grid_mode' => 'on'])->assertForbidden();
});

it('sends only the changed key, not every setting', function () {
    $device = deviceToken();
    upload($device, ['settings_rev' => 0, 'settings' => ['grid_mode' => 'auto', 'grid_on_soc' => 20, 'grid_off_soc' => 30, 'output_priority' => 2, 'charger_priority' => 2]]);

    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['charger_priority' => 3])->assertOk();

    $reply = upload($device, ['settings_rev' => 0])->json();
    expect($reply['settings'])->toBe(['charger_priority' => 3]);
});

it('does not adopt a stale inverter value right after applying a change', function () {
    $device = deviceToken();
    upload($device, ['settings_rev' => 0, 'settings' => ['charger_priority' => 2, 'grid_mode' => 'auto']]);
    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['charger_priority' => 3]);

    // the logger confirms rev 1 but its last poll still shows the old value
    upload($device, ['settings_rev' => 1, 'settings' => ['charger_priority' => 2, 'grid_mode' => 'auto']]);
    expect(Device::first()->desired_settings['charger_priority'])->toBe(3);

    // a later change to something else must not carry the stale value along
    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['grid_on_soc' => 25]);
    expect(upload($device, ['settings_rev' => 1])->json('settings'))->toBe(['grid_on_soc' => 25]);
});

it('ignores a change that sets the same value again', function () {
    upload(deviceToken(), ['settings_rev' => 0, 'settings' => ['charger_priority' => 3]]);
    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['charger_priority' => 3, 'tariff_per_kwh' => 50])
        ->assertOk()->assertJson(['pending' => false, 'settings_rev' => 0]);
});
