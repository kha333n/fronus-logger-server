<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Device;
use App\Support\Warnings;

/** Opens and closes alerts from the inverter's warning bits and the logger's heartbeat. */
class AlertTracker
{
    public const OFFLINE_AFTER = 120;   // seconds without data

    /** An alert that comes back within this many seconds continues the one that just ended. */
    public const RESUME_WITHIN = 120;

    /** Grid lost with low battery clears once the battery is this many points above the threshold. */
    public const LOW_BATTERY_CLEAR = 5;

    public function __construct(private Push $push) {}

    /** Notify the phone after the response is sent, so the logger's upload is not held up. */
    private function opened(Alert $alert, ?string $detail = null): void
    {
        if ($this->push->enabled()) {
            defer(fn () => $this->push->alertOpened($alert, $detail));
        }
    }

    /**
     * $soc, $pvW and $loadW come from the newest reading; null when that read failed.
     * $relayClosed is the logger's relay (null when unknown).
     */
    public function syncWarnings(
        Device $device, ?string $bits, int $now, ?float $soc = null, ?bool $relayClosed = null,
        ?float $pvW = null, ?float $loadW = null,
    ): void {
        $active = Warnings::active($bits);
        // With the relay wired in and open, the inverter sees no grid because the logger cut it.
        if ($relayClosed === false && isset($active['line_fail']) && $device->relayCutsGrid()) {
            unset($active['line_fail']);
        }
        $open = $device->alerts()->whereNull('ended_at')->where('code', '!=', Warnings::OFFLINE[0])->get()->keyBy('code');

        // A grid outage on its own is fine. It becomes an alert only when the battery is at or
        // below the threshold and the sun is not keeping up with the house (the battery is
        // draining). Once open it stays until the grid is back or the battery is LOW_BATTERY_CLEAR
        // points above the threshold, so a wobbling level or a failed read does not reopen it.
        [$low, $lowSeverity] = Warnings::GRID_LOST_LOW;
        $threshold = $device->grid_lost_alert_soc;
        if (isset($active['line_fail']) && $threshold !== null) {
            $isOpen = $open->has($low);
            $stays = match (true) {
                $soc === null => $isOpen,
                $isOpen => $soc < $threshold + self::LOW_BATTERY_CLEAR,
                default => $soc <= $threshold && $pvW !== null && $loadW !== null && $pvW < $loadW,
            };
            if ($stays) {
                $active[$low] = $lowSeverity;
            }
        }

        foreach ($active as $code => $severity) {
            if ($open->has($code)) {
                continue;
            }
            if ($this->resume($device, $code, $now)) {
                continue;   // it only flickered off: the same alert goes on, no new notification
            }
            $alert = $device->alerts()->create(['code' => $code, 'severity' => $severity, 'started_at' => $now]);
            $outage = $open->get('line_fail') ?? $device->alerts()->where('code', 'line_fail')->whereNull('ended_at')->first();
            if ($code === $low && $outage && $this->alreadyWarned($device, $alert, $outage->started_at)) {
                continue;   // one battery warning per grid outage
            }
            $this->opened($alert, $code === $low && $soc !== null
                ? sprintf('Battery %d%%, solar %d W, house using %d W.', round($soc), round($pvW ?? 0), round($loadW ?? 0))
                : null);
        }
        foreach ($open as $code => $alert) {
            if (! isset($active[$code])) {
                $alert->update(['ended_at' => $now]);
            }
        }
    }

    /** Reopen the same alert if it ended moments ago (the condition flickered). */
    private function resume(Device $device, string $code, int $now): bool
    {
        $recent = $device->alerts()->where('code', $code)->whereNotNull('ended_at')
            ->where('ended_at', '>=', $now - self::RESUME_WITHIN)->orderByDesc('ended_at')->first();
        $recent?->update(['ended_at' => null]);

        return $recent !== null;
    }

    private function alreadyWarned(Device $device, Alert $alert, int $outageStart): bool
    {
        return $device->alerts()->where('code', $alert->code)->where('id', '!=', $alert->id)
            ->where('started_at', '>=', $outageStart)->exists();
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
                // a short drop right after the last one continues it (no second notification)
                $recent = $device->alerts()->where('code', Warnings::OFFLINE[0])->whereNotNull('ended_at')
                    ->where('ended_at', '>=', $last - self::RESUME_WITHIN)->orderByDesc('ended_at')->first();
                if ($recent) {
                    $recent->update(['ended_at' => null]);

                    continue;
                }
                $this->opened($device->alerts()->create(['code' => Warnings::OFFLINE[0], 'severity' => Warnings::OFFLINE[1], 'started_at' => $last]));
            }
        }
    }
}
