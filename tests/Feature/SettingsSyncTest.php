<?php

use App\Models\Device;
use Illuminate\Testing\TestResponse;

function upload(string $token, array $extra = []): TestResponse
{
    $body = array_merge(batch([reading(time() - 30)]), $extra);

    return test()->withToken($token)->postJson('/api/v1/readings', $body);
}

it('sends app changes to the logger until it confirms them', function () {
    $device = deviceToken();
    upload($device, ['settings_rev' => 0])->assertJsonMissingPath('settings');

    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', [
        'grid_mode' => 'auto', 'grid_on_soc' => 25, 'grid_solar_margin' => 30, 'output_priority' => 'solar_first',
    ])->assertOk()->assertJson(['pending' => true, 'settings_rev' => 1]);

    upload($device, ['settings_rev' => 0])
        ->assertJsonPath('settings_rev', 1)
        ->assertJsonPath('settings.grid_mode', 'auto')
        ->assertJsonPath('settings.grid_solar_margin', 30);

    // logger applied it and reports rev 1 with the new values
    upload($device, ['settings_rev' => 1, 'settings' => ['grid_mode' => 'auto', 'grid_on_soc' => 25, 'grid_solar_margin' => 30, 'output_priority' => 1]])
        ->assertJsonMissingPath('settings');
    $this->withToken(appToken())->getJson('/api/v1/devices/fronus-inverter/settings')->assertJson(['pending' => false]);
});

it('adopts changes made on the logger page', function () {
    $device = deviceToken();
    upload($device, ['settings_rev' => 0, 'settings' => ['grid_mode' => 'off', 'grid_on_soc' => 30, 'grid_switch_min' => 15]]);

    expect(Device::first()->desired_settings['grid_mode'])->toBe('off');
});

it('rejects relay values out of range', function () {
    upload(deviceToken());
    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['grid_solar_margin' => 500])->assertUnprocessable();
    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['grid_switch_min' => 0])->assertUnprocessable();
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
    upload($device, ['settings_rev' => 0, 'settings' => ['grid_mode' => 'auto', 'grid_on_soc' => 20, 'output_priority' => 2, 'charger_priority' => 2]]);

    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['charger_priority' => 'solar_and_grid'])->assertOk();

    $reply = upload($device, ['settings_rev' => 0])->json();
    expect($reply['settings'])->toBe(['charger_priority' => 1]);   // this inverter: 1 = SNU
});

it('does not adopt a stale inverter value right after applying a change', function () {
    $device = deviceToken();
    upload($device, ['settings_rev' => 0, 'settings' => ['charger_priority' => 2, 'grid_mode' => 'auto']]);
    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['charger_priority' => 'solar_and_grid']);

    // the logger confirms rev 1 but its last poll still shows the old value
    upload($device, ['settings_rev' => 1, 'settings' => ['charger_priority' => 2, 'grid_mode' => 'auto']]);
    expect(Device::first()->desired_settings['charger_priority'])->toBe(1);

    // a later change to something else must not carry the stale value along
    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['grid_on_soc' => 25]);
    expect(upload($device, ['settings_rev' => 1])->json('settings'))->toBe(['grid_on_soc' => 25]);
});

it('ignores a change that sets the same value again', function () {
    upload(deviceToken(), ['settings_rev' => 0, 'settings' => ['charger_priority' => 1]]);
    $this->withToken(appToken())->putJson('/api/v1/devices/fronus-inverter/settings', ['charger_priority' => 'solar_and_grid', 'tariff_per_kwh' => 50])
        ->assertOk()->assertJson(['pending' => false, 'settings_rev' => 0]);
});

it('speaks words to the app and codes to the logger', function () {
    $device = deviceToken();
    upload($device, ['settings_rev' => 0, 'settings' => [
        'output_priority' => 2, 'charger_priority' => 1, 'buzzer' => 1, 'input_range' => 0, 'battery_type' => 6,
        'back_to_grid_v' => 46.0, 'back_to_battery_v' => 54.0, 'cutoff_v' => 42.0, 'bulk_v' => 58.4, 'float_v' => 57.2,
    ]]);
    $app = appToken();

    $this->withToken($app)->getJson('/api/v1/devices/fronus-inverter/settings')->assertOk()
        ->assertJsonPath('reported.output_priority', 'sbu')
        ->assertJsonPath('reported.charger_priority', 'solar_and_grid')
        ->assertJsonPath('reported.buzzer', 'on')
        ->assertJsonPath('options.charger_priority.values', ['solar_only', 'solar_first', 'solar_and_grid'])
        ->assertJsonPath('display.bulk_v.label', 'Bulk charging voltage')
        ->assertJsonPath('display.battery_type.label', 'Battery type')
        ->assertJsonMissingPath('display.back_to_grid_v');   // LiFePO4: the inverter uses % instead

    $this->withToken($app)->putJson('/api/v1/devices/fronus-inverter/settings', [
        'charger_priority' => 'solar_only', 'output_priority' => 'sbu',
    ])->assertOk()->assertJsonPath('desired.charger_priority', 'solar_only');

    // only what changed goes to the logger, as codes
    expect(upload($device, ['settings_rev' => 0])->json('settings'))->toBe(['charger_priority' => 2]);
});

it('only lets the app change what the inverter accepts', function () {
    $device = deviceToken();
    upload($device, ['settings_rev' => 0, 'settings' => [
        'charger_priority' => 2, 'buzzer' => 1, 'power_saving' => 0, 'led_light' => 1, 'input_range' => 0,
        'max_ac_charge_a' => 10, 'max_charge_a' => 120, 'float_v' => 57.2, 'battery_type' => 6,
    ]]);
    $app = appToken();

    $this->withToken($app)->getJson('/api/v1/devices/fronus-inverter/settings')
        ->assertJsonPath('options', fn ($o) => array_keys($o) === [
            'output_priority', 'charger_priority', 'max_ac_charge_a', 'input_range',
            'buzzer', 'backlight', 'source_alarm', 'lcd_return', 'overload_restart', 'over_temp_restart',
            'overload_bypass', 'fault_record', 'led_light',
        ])
        ->assertJsonPath('reported.led_light', 'on');
    $this->withToken($app)->getJson('/api/v1/devices/fronus-inverter')
        ->assertJsonPath('inverter.float_v', 57.2)               // still shown, read-only
        ->assertJsonPath('inverter.max_charge_a', 120)
        ->assertJsonMissingPath('inverter.back_to_grid_v');

    // refused by the inverter, or not settable on this model: nothing to send
    $this->withToken($app)->putJson('/api/v1/devices/fronus-inverter/settings', ['float_v' => 56.0, 'max_charge_a' => 60, 'power_saving' => 'on'])
        ->assertOk();
    expect(Device::first()->settings_rev)->toBe(0)
        ->and(upload($device, ['settings_rev' => 0])->json('settings'))->toBeNull();

    // tested on the inverter: sent as codes
    $this->withToken($app)->putJson('/api/v1/devices/fronus-inverter/settings', [
        'buzzer' => 'off', 'led_light' => 'off', 'input_range' => 'ups', 'max_ac_charge_a' => 20,
    ])->assertOk();
    expect(upload($device, ['settings_rev' => 0])->json('settings'))
        ->toBe(['max_ac_charge_a' => 20, 'input_range' => 1, 'buzzer' => 0, 'led_light' => 0]);

    $this->withToken($app)->putJson('/api/v1/devices/fronus-inverter/settings', ['charger_priority' => 3])
        ->assertStatus(422);                                     // codes are not accepted from the app
    $this->withToken($app)->putJson('/api/v1/devices/fronus-inverter/settings', ['max_ac_charge_a' => 25])
        ->assertStatus(422);                                     // not a value the inverter offers

});
