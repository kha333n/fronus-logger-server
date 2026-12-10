<?php

namespace App\Console\Commands;

use App\Services\AlertTracker;
use Illuminate\Console\Command;

/** Raises a "logger offline" alert when a logger stops sending. Runs every minute. */
class WatchCommand extends Command
{
    protected $signature = 'fronus:watch';

    protected $description = 'Open alerts for loggers that stopped sending data';

    public function handle(AlertTracker $alerts): int
    {
        $alerts->checkOffline(time());

        return self::SUCCESS;
    }
}
