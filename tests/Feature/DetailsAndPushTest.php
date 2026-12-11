<?php

use App\Models\Alert;
use App\Models\Device;
use App\Models\PushToken;
use App\Services\AlertTracker;
use App\Services\Push;
use Illuminate\Support\Facades\Http;

it('shows the inverter settings, logger health and today in the device details', function () {
    $this->withToken(deviceToken())->postJson('/api/v1/readings', [
        ...batch([reading(time() - 5)]),
        'settings' => ['output_priority' => 2, 'charger_priority' => 2, 'max_charge_a' => 120, 'buzzer' => 0, 'battery_type' => 6],
        'logger' => ['rssi' => -61, 'free_heap' => 145000, 'uptime_s' => 3600],
        'network' => ['ip' => '192.168.1.20', 'ssid' => 'home'],
    ])->assertSuccessful();

    $this->withToken(appToken())->getJson('/api/v1/devices/fronus-inverter')->assertOk()
        ->assertJsonPath('inverter.output_priority', 'sbu')
        ->assertJsonPath('inverter.charger_priority', 'solar_only')
        ->assertJsonPath('inverter.buzzer', 'off')
        ->assertJsonPath('inverter.battery_type', 'LiFePO4 (LIL)')
        ->assertJsonPath('logger.rssi', -61)
        ->assertJsonPath('logger.queued', 1)
        ->assertJsonPath('logger.fw', '0.1.0')
        ->assertJsonPath('logger.ip', '192.168.1.20')
        ->assertJsonStructure(['today_totals' => ['load_kwh', 'house_sun_kwh', 'saved', 'wasted', 'self_powered_pct']]);
});

it('registers and removes the phone for push notifications', function () {
    $app = appToken();
    $this->withToken($app)->postJson('/api/v1/push-token', ['token' => 'abc123', 'platform' => 'android'])->assertNoContent();
    $this->withToken($app)->postJson('/api/v1/push-token', ['token' => 'abc123'])->assertNoContent();
    expect(PushToken::count())->toBe(1);

    $this->withToken($app)->deleteJson('/api/v1/push-token', ['token' => 'abc123'])->assertNoContent();
    expect(PushToken::count())->toBe(0);
});

it('pushes new warnings to the phone, not info', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    openssl_pkey_export($key, $pem);
    $file = tempnam(sys_get_temp_dir(), 'fcm');
    file_put_contents($file, json_encode(['project_id' => 'demo', 'client_email' => 'push@demo.iam', 'private_key' => $pem]));
    config(['fronus.fcm.credentials' => $file]);
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']),
        'fcm.googleapis.com/*' => Http::response(['name' => 'ok']),
    ]);
    PushToken::create(['user_id' => owner()->id, 'token' => 'phone-1']);
    $device = Device::create(['name' => 'fronus-inverter']);
    $push = app(Push::class);

    expect($push->alertOpened(new Alert(['code' => 'line_fail', 'severity' => 'info', 'started_at' => time()])))->toBeNull();
    Http::assertNothingSent();

    $push->alertOpened(new Alert(['code' => 'over_load', 'severity' => 'warning', 'started_at' => time()]));
    Http::assertSent(fn ($r) => str_contains($r->url(), 'fcm.googleapis.com/v1/projects/demo/messages:send')
        && $r['message']['token'] === 'phone-1'
        && $r['message']['notification']['body'] === 'Overload'
        && $r['message']['android']['notification']['channel_id'] === 'alerts');
    unlink($file);
});
