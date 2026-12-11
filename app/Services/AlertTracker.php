<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Device;
use App\Support\Warnings;

/** Opens and closes alerts from the inverter's warning bits and the logger's heartbeat. */
class AlertTracker
{
    public const OFFLINE_AFTER = 120;   // seconds without data

    public function __construct(private Push $push) {}

    /** Notify the phone after the response is sent, so the logger's upload is not held up. */
    private function opened(Alert $alert): void
    {
        if ($this->push->enabled()) {
            defer(fn () => $this->push->alertOpened($alert));
        }
    }

    public function syncWarnings(Device $device, ?string $bits, int $now, ?float $soc = null): void
    {
        $active = Warnings::active($bits);
        $threshold = $device->grid_lost_alert_soc;
        if (isset($active['line_fail']) && $threshold !== null && $soc !== null && $soc <= $threshold) {
            $active[Warnings::GRID_LOST_LOW[0]] = Warnings::GRID_LOST_LOW[1];
        }
        $open = $device->alerts()->whereNull('ended_at')->where('code', '!=', Warnings::OFFLINE[0])->get()->keyBy('code');

        foreach ($active as $code => $severity) {
            if (! $open->has($code)) {
                $this->opened($device->alerts()->create(['code' => $code, 'severity' => $severity, 'started_at' => $now]));
            }
        }
        foreach ($open as $code => $alert) {
            if (! isset($active[$code])) {
                $alert->update(['ended_at' => $now]);
            }
        }
    }

    public function seen(Device $device, int $now): void
    {
        $device->alerts()->where('code', Warnings::OFFLINE[0])->whereNull('ended_at')->update(['ended_at' => $now]);
    }

    /** Called every minute by the scheduler. */
    public function checkOffline(int $now): void
    {
        foreach (Device::whereNotNull('last_seen_at')->get() as $device) {
            $last = $device->last_seen_at->getTimestamp();
            $isOpen = $device->alerts()->where('code', Warnings::OFFLINE[0])->whereNull('ended_at')->exists();
            if ($now - $last > self::OFFLINE_AFTER && ! $isOpen) {
                $this->opened($device->alerts()->create(['code' => Warnings::OFFLINE[0], 'severity' => Warnings::OFFLINE[1], 'started_at' => $last]));
            }
        }
    }
}
