<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\SummaryBuilder;
use App\Support\EnergyTotals;
use App\Support\InverterSettings;
use App\Support\TariffBook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Read endpoints for the Android app. All times are unix seconds (UTC). */
class DeviceController extends Controller
{
    private const MAX_READINGS = 5000;

    private const MAX_SUMMARIES = 2000;

    public function index(): JsonResponse
    {
        $devices = Device::with('latestReading')->orderBy('name')->get();

        return response()->json(['devices' => $devices->map(fn (Device $d) => $this->deviceJson($d))]);
    }

    /** Device, its latest reading, and today's and this hour's summaries so far. */
    public function show(Device $device, SummaryBuilder $builder): JsonResponse
    {
        $device->load('latestReading');
        $now = time();
        $today = $device->summaries()->where('period', 'day')
            ->where('period_start', $builder->periodStart('day', $now))->first();
        $hour = $device->summaries()->where('period', 'hour')
            ->where('period_start', $builder->periodStart('hour', $now))->first();

        $energy = new EnergyTotals($device, new TariffBook($device));

        return response()->json([
            ...$this->deviceJson($device),
            'today' => $today,
            'this_hour' => $hour,
            'today_totals' => $energy->totals(collect($today ? [$today] : [])),
            // What the inverter reports now, in words (same values as settings 'reported').
            'inverter' => InverterSettings::current($device->settings),
            'logger' => [
                'fw' => $device->firmware,
                'ip' => $device->network['ip'] ?? null,
                'ssid' => $device->network['ssid'] ?? null,
                'last_upload_at' => $device->last_seen_at?->getTimestamp(),
                ...($device->logger ?? []),
            ],
        ]);
    }

    /** Raw readings, oldest first. Defaults to the last hour. */
    public function readings(Request $request, Device $device): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'integer', 'min:0'],
            'to' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_READINGS],
        ]);
        $to = $data['to'] ?? time();
        $from = $data['from'] ?? $to - 3600;
        $limit = $data['limit'] ?? 2000;

        $rows = $device->readings()
            ->where('ts', '>=', $from)->where('ts', '<=', $to)
            ->orderBy('ts')->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit)->values()->each(fn ($r) => $r->setRelation('device', $device));

        return response()->json([
            'from' => $from,
            'to' => $to,
            'readings' => $rows,
            'next_from' => $more ? $rows->last()->ts + 1 : null,   // pass as "from" to get the rest
        ]);
    }

    /** 5-minute, hourly or daily summaries, oldest first. Defaults: 24 h, 48 h or 30 days. */
    public function summaries(Request $request, Device $device): JsonResponse
    {
        $data = $request->validate([
            'period' => ['required', 'in:5min,hour,day'],
            'from' => ['nullable', 'integer', 'min:0'],
            'to' => ['nullable', 'integer', 'min:0'],
        ]);
        $to = $data['to'] ?? time();
        $from = $data['from'] ?? $to - match ($data['period']) {
            '5min' => 86400, 'hour' => 48 * 3600, 'day' => 30 * 86400
        };

        $rows = $device->summaries()
            ->where('period', $data['period'])
            ->where('period_start', '>=', $from)->where('period_start', '<=', $to)
            ->orderBy('period_start')->limit(self::MAX_SUMMARIES)->get();

        return response()->json([
            'period' => $data['period'],
            'timezone' => config('fronus.timezone'),
            'from' => $from,
            'to' => $to,
            'summaries' => $rows,
        ]);
    }

    private function deviceJson(Device $d): array
    {
        $d->latestReading?->setRelation('device', $d);
        $latestTs = $d->latestReading?->ts;

        return [
            'name' => $d->name,
            'model' => $d->model,
            'firmware' => $d->firmware,
            'settings' => $d->settings,
            'warnings_raw' => $d->warnings_raw,
            'last_seen_at' => $d->last_seen_at?->getTimestamp(),
            'latest' => $d->latestReading,
            'age_seconds' => $latestTs !== null ? max(0, time() - $latestTs) : null,
            'online' => $d->last_seen_at !== null && $d->last_seen_at->getTimestamp() > time() - 60,
            // Logger's address on its home network. The app can talk to it directly
            // (ESPHome web API: /events for live values, digest auth) when on the same Wi-Fi.
            'local' => $d->network,
            'active_alerts' => $d->alerts()->shown()->whereNull('ended_at')->orderByDesc('started_at')->get(),
            'settings_pending' => $d->applied_rev < $d->settings_rev,
            'inverter_loss_w' => $d->lossW(),
            // false while the relay is not wired in: then no grid voltage means a real outage.
            'relay_cuts_grid' => $d->relayCutsGrid(),
        ];
    }
}
