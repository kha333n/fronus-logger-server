<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('fronus:summarize')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('fronus:prune')->dailyAt('22:30')->withoutOverlapping();   // 03:30 in Pakistan (UTC+5)
Schedule::command('fronus:watch')->everyMinute()->withoutOverlapping();
