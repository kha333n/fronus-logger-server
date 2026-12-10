<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Services\SummaryBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Rebuilds hourly and daily summaries. By default it covers the last two hours
 * and anything the device uploaded late (after an outage). Runs every 5 minutes.
 */
class SummarizeCommand extends Command
{
    protected $signature = 'fronus:summarize {--from= : Rebuild from this date (Y-m-d), e.g. after changing settings}';

    protected $description = 'Build hourly and daily summaries from raw readings';

    public function handle(SummaryBuilder $builder): int
    {
        $now = time();
        $from = $this->option('from')
            ? CarbonImmutable::parse($this->option('from'), config('fronus.timezone'))->getTimestamp()
            : null;

        foreach (Device::all() as $device) {
            $seen = $device->dirty_since;
            $start = $from ?? min($seen ?? PHP_INT_MAX, $now - 7200);
            $count = $builder->rebuild($device, $start, $now);

            // Clear the marker unless new late data arrived while we were working.
            Device::whereKey($device->id)->where('dirty_since', $seen)->update(['dirty_since' => null]);
            $this->line("{$device->name}: {$count} summaries updated");
        }

        return self::SUCCESS;
    }
}
