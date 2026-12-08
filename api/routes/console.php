<?php

use Illuminate\Support\Facades\Schedule;

// XML motoru (CLAUDE.md §5.3): feed bazlı cron'lar import:schedule-due içinde değerlendirilir
Schedule::command('import:schedule-due')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('catalog:recalculate-stale')->everyTenMinutes()->withoutOverlapping();
Schedule::command('import:prune-archives')->dailyAt('04:30');
Schedule::command('horizon:snapshot')->everyFiveMinutes();
