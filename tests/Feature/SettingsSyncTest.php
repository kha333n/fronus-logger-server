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
        'grid_mode' => 'auto', 'grid_on_soc' => 25, 'grid_off_soc' => 70, 'output_priority' => 'solar_first',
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

    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['charger_priority' => 'solar_and_grid'])->assertOk();

    $reply = upload($device, ['settings_rev' => 0])->json();
    expect($reply['settings'])->toBe(['charger_priority' => 3]);
});

it('does not adopt a stale inverter value right after applying a change', function () {
    $device = deviceToken();
    upload($device, ['settings_rev' => 0, 'settings' => ['charger_priority' => 2, 'grid_mode' => 'auto']]);
    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['charger_priority' => 'solar_and_grid']);

    // the logger confirms rev 1 but its last poll still shows the old value
    upload($device, ['settings_rev' => 1, 'settings' => ['charger_priority' => 2, 'grid_mode' => 'auto']]);
    expect(Device::first()->desired_settings['charger_priority'])->toBe(3);

    // a later change to something else must not carry the stale value along
    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['grid_on_soc' => 25]);
    expect(upload($device, ['settings_rev' => 1])->json('settings'))->toBe(['grid_on_soc' => 25]);
});

it('ignores a change that sets the same value again', function () {
    upload(deviceToken(), ['settings_rev' => 0, 'settings' => ['charger_priority' => 3]]);
    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['charger_priority' => 'solar_and_grid', 'tariff_per_kwh' => 50])
        ->assertOk()->assertJson(['pending' => false, 'settings_rev' => 0]);
});

it('speaks words to the app and codes to the logger', function () {
    $device = deviceToken();
    upload($device, ['settings_rev' => 0, 'settings' => [
        'output_priority' => 2, 'charger_priority' => 3, 'buzzer' => 1, 'input_range' => 0, 'battery_type' => 6,
        'back_to_grid_v' => 46.0, 'back_to_battery_v' => 54.0, 'cutoff_v' => 42.0, 'bulk_v' => 58.4, 'float_v' => 57.2,
    ]]);
    $app = appToken();

    $this->withToken($app)->getJson('/api/v1/devices/fronus-inverter/settings')->assertOk()
        ->assertJsonPath('reported.output_priority', 'sbu')
        ->assertJsonPath('reported.charger_priority', 'solar_and_grid')
        ->assertJsonPath('reported.buzzer', 'on')
        ->assertJsonPath('options.charger_priority.values', ['solar_only', 'solar_first', 'solar_and_grid'])
        ->assertJsonPath('options.back_to_battery_v.labels.0', 'Battery full')
        ->assertSee('"labels":{"0":"Battery full"}', false)
        ->assertJsonMissingPath('options.battery_type');   // shown, never changed from the app

    $this->withToken($app)->putJson('/api/v1/devices/fronus-inverter/settings', [
        'charger_priority' => 'solar_only', 'buzzer' => 'off', 'float_v' => 56.4, 'output_priority' => 'sbu',
    ])->assertOk()->assertJsonPath('desired.charger_priority', 'solar_only')->assertJsonPath('desired.buzzer', 'off');

    // only what changed goes to the logger, as codes
    expect(upload($device, ['settings_rev' => 0])->json('settings'))
        ->toEqualCanonicalizing(['charger_priority' => 2, 'buzzer' => 0, 'float_v' => 56.4]);
});

it('refuses settings that do not fit together or are not offered', function () {
    $device = deviceToken();
    upload($device, ['settings_rev' => 0, 'settings' => ['back_to_grid_v' => 46.0, 'back_to_battery_v' => 54.0, 'cutoff_v' => 42.0, 'bulk_v' => 56.0]]);
    $app = appToken();

    $this->withToken($app)->putJson('/api/v1/devices/fronus-inverter/settings', ['back_to_battery_v' => 45])
        ->assertStatus(422)->assertJsonValidationErrors('back_to_battery_v');
    $this->withToken($app)->putJson('/api/v1/devices/fronus-inverter/settings', ['back_to_grid_v' => 51, 'back_to_battery_v' => 0])
        ->assertOk();                                                   // 0 = battery full, always above
    $this->withToken($app)->putJson('/api/v1/devices/fronus-inverter/settings', ['float_v' => 57.0])
        ->assertStatus(422)->assertJsonValidationErrors('float_v');     // above bulk 56.0
    $this->withToken($app)->putJson('/api/v1/devices/fronus-inverter/settings', ['charger_priority' => 3])
        ->assertStatus(422);                                            // codes are not accepted from the app
    $this->withToken($app)->putJson('/api/v1/devices/fronus-inverter/settings', ['battery_type' => 'agm'])
        ->assertOk();
    expect(Device::first()->pending_settings)->not->toHaveKey('battery_type');
});
