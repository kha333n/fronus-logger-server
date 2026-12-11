<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\SettingsSync;
use App\Support\InverterSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * GET/PUT /api/v1/devices/{name}/settings. Grid relay and inverter settings go
 * to the logger on its next upload (within ~10 s); tariff stays on the server.
 * Inverter values are words in the API and codes towards the logger.
 */
class SettingsController extends Controller
{
    public function show(Device $device): JsonResponse
    {
        return response()->json($this->json($device));
    }

    public function update(Request $request, Device $device, SettingsSync $sync): JsonResponse
    {
        $logger = array_map(fn ($r) => ['sometimes', ...$r], Device::LOGGER_SETTINGS);
        $data = $request->validate([
            ...$logger,
            ...InverterSettings::rules(),
            'tariff_per_kwh' => ['sometimes', 'nullable', 'numeric', 'between:0,1000'],
            'currency' => ['sometimes', 'string', 'max:8'],
            'tariff_from' => ['sometimes', 'date_format:Y-m-d'],   // back-date a price; default: now
            'grid_lost_alert_soc' => ['sometimes', 'nullable', 'integer', 'between:5,95'],  // null: never alert
            'inverter_loss_w' => ['sometimes', 'integer', 'between:0,500'],                 // inverter's own grid draw
        ]);

        // The logger speaks the inverter's codes; keep only values that really change.
        $current = $device->desired_settings ?? $device->settings ?? [];
        $requested = InverterSettings::toCodes(array_intersect_key($data, array_flip(Device::remoteKeys())));
        $remote = array_filter(
            $requested,
            fn ($value, $key) => ! array_key_exists($key, $current) || $current[$key] != $value,
            ARRAY_FILTER_USE_BOTH,
        );
        $this->checkCombination(array_merge($current, $remote), array_keys($remote));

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

    /** Settings that only make sense together, checked when one of them changes. */
    private function checkCombination(array $s, array $changed): void
    {
        $touches = fn (string ...$keys) => array_intersect($keys, $changed) !== [];
        $errors = [];
        if ($touches('grid_on_soc', 'grid_off_soc') && isset($s['grid_on_soc'], $s['grid_off_soc']) && $s['grid_off_soc'] <= $s['grid_on_soc']) {
            $errors['grid_off_soc'] = 'Grid off % must be above grid on %.';
        }
        if ($touches('back_to_grid_v', 'back_to_battery_v') && isset($s['back_to_grid_v'], $s['back_to_battery_v'])
            && $s['back_to_battery_v'] != 0 && $s['back_to_battery_v'] <= $s['back_to_grid_v']) {
            $errors['back_to_battery_v'] = 'Back to battery must be above switch to grid.';
        }
        if ($touches('back_to_grid_v', 'cutoff_v') && isset($s['back_to_grid_v'], $s['cutoff_v']) && $s['back_to_grid_v'] <= $s['cutoff_v']) {
            $errors['back_to_grid_v'] = 'Switch to grid must be above the low battery cut-off.';
        }
        if ($touches('bulk_v', 'float_v') && isset($s['bulk_v'], $s['float_v']) && $s['float_v'] > $s['bulk_v']) {
            $errors['float_v'] = 'Float voltage cannot be above bulk voltage.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function json(Device $device): array
    {
        return [
            // Inverter values in words (InverterSettings); relay settings as they are.
            'desired' => InverterSettings::toApi($device->desired_settings),
            'reported' => InverterSettings::toApi($device->settings),   // what the logger last reported
            'pending' => $device->applied_rev < $device->settings_rev,
            'settings_rev' => $device->settings_rev,
            'applied_rev' => $device->applied_rev,
            'tariff_per_kwh' => $device->tariff_per_kwh,
            'currency' => $device->currency,
            'grid_lost_alert_soc' => $device->grid_lost_alert_soc,
            'inverter_loss_w' => $device->lossW(),
            'tariff_history' => $device->tariffs()->orderByDesc('effective_from')->orderByDesc('id')->limit(50)->get(),
            'options' => InverterSettings::options(),   // what the app may change
            'display' => InverterSettings::display(),   // labels for everything it shows
        ];
    }
}
