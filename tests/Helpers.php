<?php

use App\Models\User;

function owner(): User
{
    return User::firstOrCreate(
        ['username' => 'owner'],
        ['name' => 'Owner', 'email' => 'owner@test.local', 'password' => 'secret-password'],
    );
}

function deviceToken(): string
{
    return owner()->createToken('logger: test', ['readings:write'])->plainTextToken;
}

function appToken(): string
{
    return owner()->createToken('app: test', ['read', 'write'])->plainTextToken;
}

/** One reading as the ESP32 sends it. */
function reading(int $ts, array $overrides = []): array
{
    return array_merge([
        'ts' => $ts, 'grid_v' => 231.5, 'grid_hz' => 50.0, 'out_v' => 230.0, 'out_hz' => 49.9,
        'load_va' => 207, 'load_w' => 300, 'load_pct' => 3, 'bus_v' => 384,
        'batt_v' => 51.8, 'batt_chg_a' => 0, 'batt_dis_a' => 4, 'soc' => 50, 'temp_c' => 21,
        'pv_v' => 0.0, 'pv_a' => 0.0, 'pv_w' => 600, 'mode' => 'B',
        'load_on' => true, 'charging' => false, 'scc_charging' => false, 'ac_charging' => false,
        'warning' => false, 'fault' => false, 'grid_connected' => true,
    ], $overrides);
}

function batch(array $readings, string $device = 'fronus-inverter'): array
{
    return [
        'device' => $device, 'fw' => '0.1.0', 'model' => 'VMII-NXPW5KW', 'sent_at' => time(),
        'queued' => count($readings), 'thinned' => 0, 'warnings_raw' => '1000',
        'settings' => ['output_priority' => 2, 'grid_mode' => 'on', 'grid_on_soc' => 30],
        'readings' => $readings,
    ];
}
