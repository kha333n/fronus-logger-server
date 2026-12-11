<?php

namespace App\Services;

use App\Models\Device;
use App\Support\InverterSettings;

/**
 * Keeps the app's settings and the logger's settings in step.
 *
 * A change from the app bumps settings_rev and records ONLY the changed keys
 * in pending_settings. The logger sends the revision it last applied with
 * every batch; while it is behind, the upload reply carries just those keys,
 * so nothing else is re-applied. When the logger is up to date, what it
 * reports (e.g. a change made on its own web page) becomes the desired state,
 * except inverter settings right after a change: the logger reports the
 * inverter's value from its last poll, which can still be the old one.
 */
class SettingsSync
{
    /** Seconds after a confirmation during which reported inverter settings are not trusted. */
    public const SETTLE_SECONDS = 90;

    /** @return array|null settings to send back to the logger, or null */
    public function sync(Device $device, array $payload): ?array
    {
        $reported = array_intersect_key($payload['settings'] ?? [], array_flip(Device::remoteKeys()));
        $loggerRev = (int) ($payload['settings_rev'] ?? 0);

        if ($loggerRev > $device->settings_rev) {
            $device->settings_rev = $loggerRev;    // backend was reset; follow the logger
        }
        $wasBehind = $device->applied_rev < $device->settings_rev;
        $device->applied_rev = min($loggerRev, $device->settings_rev);

        if ($device->applied_rev < $device->settings_rev) {
            $pending = $device->pending_settings ?: $device->desired_settings;
            return $pending ? ['settings_rev' => $device->settings_rev, 'settings' => $pending] : null;
        }
        if ($wasBehind) {
            $device->pending_settings = null;
            $device->settings_applied_at = now();
        }

        $settling = $device->settings_applied_at !== null
            && $device->settings_applied_at->gt(now()->subSeconds(self::SETTLE_SECONDS));
        if ($settling) {
            $reported = array_diff_key($reported, array_flip(InverterSettings::keys()));
        }
        if ($reported !== []) {
            $device->desired_settings = array_merge($device->desired_settings ?? [], $reported);
        }

        return null;
    }

    /** Apply a change from the app: only these keys go to the logger. */
    public function change(Device $device, array $changes): void
    {
        $stillPending = $device->applied_rev < $device->settings_rev ? ($device->pending_settings ?? []) : [];
        $device->pending_settings = array_merge($stillPending, $changes);
        $device->desired_settings = array_merge($device->desired_settings ?? $device->settings ?? [], $changes);
        $device->settings_rev++;
        $device->save();
    }
}
