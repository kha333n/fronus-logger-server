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
