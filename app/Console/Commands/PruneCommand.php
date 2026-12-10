<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Services\SummaryBuilder;
use Illuminate\Console\Command;

/** Deletes raw readings older than fronus.raw_retention_days, after summarising them. Runs daily. */
class PruneCommand extends Command
{
    protected $signature = 'fronus:prune';

    protected $description = 'Delete old raw readings (their summaries are kept)';

    public function handle(SummaryBuilder $builder): int
    {
        $days = config('fronus.raw_retention_days');
        $cutoff = $builder->periodStart('day', time() - $days * 86400);   // whole local days only

        foreach (Device::all() as $device) {
            $oldest = $device->readings()->where('ts', '<', $cutoff)->min('ts');
            if ($oldest === null) {
                continue;
            }
            // Make sure every day being deleted has its summaries first.
            for ($day = $builder->periodStart('day', $oldest); $day < $cutoff; $day = $builder->periodEnd('day', $day)) {
                $hasDay = $device->summaries()->where('period', 'day')->where('period_start', $day)->exists();
                if (! $hasDay) {
                    $builder->rebuild($device, $day, $builder->periodEnd('day', $day) - 1);
                }
            }
            $deleted = $device->readings()->where('ts', '<', $cutoff)->delete();
            $this->line("{$device->name}: deleted {$deleted} raw readings older than {$days} days");
        }

        return self::SUCCESS;
    }
}
