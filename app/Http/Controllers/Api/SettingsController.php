<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\SettingsSync;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * GET/PUT /api/v1/devices/{name}/settings. Grid relay and inverter priorities go
 * to the logger on its next upload (within ~10 s); tariff stays on the server.
 */
class SettingsController extends Controller
{
    public function show(Device $device): JsonResponse
    {
        return response()->json($this->json($device));
    }

    public function update(Request $request, Device $device, SettingsSync $sync): JsonResponse
    {
        $rules = array_map(fn ($r) => ['sometimes', ...$r], Device::REMOTE_SETTINGS);
        $data = $request->validate([
            ...$rules,
            'tariff_per_kwh' => ['sometimes', 'nullable', 'numeric', 'between:0,1000'],
            'currency' => ['sometimes', 'string', 'max:8'],
            'tariff_from' => ['sometimes', 'date_format:Y-m-d'],   // back-date a price; default: now
            'grid_lost_alert_soc' => ['sometimes', 'nullable', 'integer', 'between:5,95'],  // null: never alert
            'inverter_loss_w' => ['sometimes', 'integer', 'between:0,500'],                 // inverter's own grid draw
        ]);

        $current = $device->desired_settings ?? $device->settings ?? [];
        $remote = array_filter(
            array_intersect_key($data, Device::REMOTE_SETTINGS),
            fn ($value, $key) => ! array_key_exists($key, $current) || $current[$key] != $value,
            ARRAY_FILTER_USE_BOTH,
        );
        $merged = array_merge($device->desired_settings ?? $device->settings ?? [], $remote);
        if (isset($merged['grid_on_soc'], $merged['grid_off_soc']) && $merged['grid_off_soc'] <= $merged['grid_on_soc']) {
            throw ValidationException::withMessages(['grid_off_soc' => 'Grid off % must be above grid on %.']);
        }

        $newRate = array_key_exists('tariff_per_kwh', $data) && $data['tariff_per_kwh'] !== null
            && (float) $data['tariff_per_kwh'] !== (float) $device->tariff_per_kwh;
        foreach (['tariff_per_kwh', 'currency'] as $key) {
            if (array_key_exists($key, $data)) {
                $device->{$key} = $data[$key];
            }
        }
        if (array_key_exists('inverter_loss_w', $data)) {
            $device->inverter_loss_w = $data['inverter_loss_w'];
        }
        if (array_key_exists('grid_lost_alert_soc', $data)) {
            $device->grid_lost_alert_soc = $data['grid_lost_alert_soc'];
        }
        if ($newRate || isset($data['tariff_from'])) {
            $from = isset($data['tariff_from'])
                ? CarbonImmutable::parse($data['tariff_from'], config('fronus.timezone'))->startOfDay()->getTimestamp()
                : time();
            $device->tariffs()->create([
                'rate_per_kwh' => $device->tariff_per_kwh,
                'currency' => $device->currency,
                'effective_from' => $from,
            ]);
        }
        $remote !== [] ? $sync->change($device, $remote) : $device->save();

        return response()->json($this->json($device->fresh()));
    }

    private function json(Device $device): array
    {
        return [
            'desired' => $device->desired_settings,
            'reported' => $device->settings,                 // what the logger last reported
            'pending' => $device->applied_rev < $device->settings_rev,
            'settings_rev' => $device->settings_rev,
            'applied_rev' => $device->applied_rev,
            'tariff_per_kwh' => $device->tariff_per_kwh,
            'currency' => $device->currency,
            'grid_lost_alert_soc' => $device->grid_lost_alert_soc,
            'inverter_loss_w' => $device->lossW(),
            'tariff_history' => $device->tariffs()->orderByDesc('effective_from')->orderByDesc('id')->limit(50)->get(),
        ];
    }
}
