<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Reading;
use Illuminate\Support\Facades\DB;

/**
 * Stores one batch from the logger. Bad readings are skipped, not rejected:
 * a 4xx would make the device resend the same batch forever.
 */
class ReadingIngester
{
    public function __construct(private SettingsSync $settings, private AlertTracker $alerts) {}

    private const OLDEST_TS = 1577836800; // 2020-01-01, anything older is a clock error

    /** @return array{accepted:int, inserted:int, skipped:int, settings_rev?:int, settings?:array} */
    public function ingest(array $payload): array
    {
        $device = Device::firstOrNew(['name' => $payload['device']]);
        foreach (['model' => 'model', 'fw' => 'firmware', 'warnings_raw' => 'warnings_raw'] as $in => $column) {
            if (isset($payload[$in]) && $payload[$in] !== '') {
                $device->{$column} = $payload[$in];
            }
        }
        if (isset($payload['settings']) && is_array($payload['settings'])) {
            $device->settings = $this->cleanSettings($payload['settings']);
        }
        if (isset($payload['network']) && is_array($payload['network'])) {
            $device->network = $this->cleanSettings($payload['network']);
        }
        $device->last_seen_at = now();
        $reply = $this->settings->sync($device, $payload);

        $rows = [];
        $skipped = 0;
        $now = time();
        foreach ($payload['readings'] as $reading) {
            $row = $this->cleanReading($reading, $now);
            $row === null ? $skipped++ : $rows[] = $row;
        }

        $inserted = DB::transaction(function () use ($device, $rows) {
            $device->save();
            if ($rows === []) {
                return 0;
            }
            foreach ($rows as &$row) {
                $row['device_id'] = $device->id;
            }
            unset($row);
            $inserted = Reading::insertOrIgnore($rows);
            if ($inserted > 0) {
                $device->markDirty(min(array_column($rows, 'ts')));
                $device->save();
            }

            $this->alerts->seen($device, time());
            $latest = $rows === [] ? null : array_reduce($rows, fn ($a, $r) => $a === null || $r['ts'] > $a['ts'] ? $r : $a);
            $this->alerts->syncWarnings($device, $device->warnings_raw, time(), $latest['soc'] ?? $device->latestReading?->soc);

            return $inserted;
        });

        return ['accepted' => count($payload['readings']), 'inserted' => $inserted, 'skipped' => $skipped, ...($reply ?? [])];
    }

    private function cleanReading(mixed $reading, int $now): ?array
    {
        if (! is_array($reading)) {
            return null;
        }
        $ts = filter_var($reading['ts'] ?? null, FILTER_VALIDATE_INT);
        if ($ts === false || $ts < self::OLDEST_TS || $ts > $now + 86400) {
            return null;
        }

        $row = ['ts' => $ts];
        foreach (Reading::NUMERIC as $key) {
            $value = $reading[$key] ?? null;
            $row[$key] = is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
        }
        $mode = $reading['mode'] ?? null;
        $row['mode'] = is_string($mode) && preg_match('/^[A-Z]$/', $mode) ? $mode : null;
        foreach (Reading::FLAGS as $key) {
            $row[$key] = filter_var($reading[$key] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
        }
        if (self::bypassBlind($row)) {
            $row['load_w'] = $row['load_va'] = $row['load_pct'] = null;   // not measured, not zero
        }

        return $row;
    }

    /**
     * In line mode with the grid passed straight through (not charging), Voltronic
     * inverters stop measuring the load and report exactly 0 W / 0 VA / 0 % while
     * the output is live. Those zeros are "unknown", not "nothing used".
     */
    public static function bypassBlind(array $r): bool
    {
        return ($r['mode'] ?? null) === 'L'
            && ($r['load_w'] ?? null) === 0.0 && ($r['load_va'] ?? null) === 0.0 && ($r['load_pct'] ?? null) === 0.0
            && ($r['out_v'] ?? 0) > 100;
    }

    /** Keep only short keys with scalar values, so the JSON column stays small. */
    private function cleanSettings(array $settings): array
    {
        $clean = [];
        foreach (array_slice($settings, 0, 40, true) as $key => $value) {
            if (is_string($key) && preg_match('/^[a-z0-9_]{1,40}$/', $key) && (is_scalar($value) || $value === null)) {
                if (is_string($value) && is_numeric($value)) {
                    $value += 0;
                }
                $clean[$key] = is_string($value) ? mb_substr($value, 0, 64) : $value;
            }
        }

        return $clean;
    }
}
