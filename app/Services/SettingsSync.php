<?php

namespace App\Services;

use App\Models\Device;

/**
 * Keeps the app's settings and the logger's settings in step.
 *
 * Changes from the app bump settings_rev. The logger sends the revision it last
 * applied with every batch; while it is behind, the upload reply carries the
 * desired settings. When the logger is up to date, whatever it reports (for
 * example a change made on its own web page) becomes the desired state.
 */
class SettingsSync
{
    /** @return array|null settings to send back to the logger, or null */
    public function sync(Device $device, array $payload): ?array
    {
        $reported = array_intersect_key($payload['settings'] ?? [], Device::REMOTE_SETTINGS);
        $loggerRev = (int) ($payload['settings_rev'] ?? 0);

        if ($loggerRev > $device->settings_rev) {
            $device->settings_rev = $loggerRev;    // backend was reset; follow the logger
        }
        $device->applied_rev = min($loggerRev, $device->settings_rev);

        if ($device->applied_rev < $device->settings_rev && $device->desired_settings) {
            return ['settings_rev' => $device->settings_rev, 'settings' => $device->desired_settings];
        }
        if ($reported !== []) {
            $device->desired_settings = array_merge($device->desired_settings ?? [], $reported);
        }

        return null;
    }

    /** Apply a change from the app. */
    public function change(Device $device, array $changes): void
    {
        $device->desired_settings = array_merge($device->desired_settings ?? $device->settings ?? [], $changes);
        $device->settings_rev++;
        $device->save();
    }
}
