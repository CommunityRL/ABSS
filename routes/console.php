<?php

use Illuminate\Support\Facades\Schedule;

// NFR-10 / SDD 15.2: daily encrypted backup. Needs `php artisan schedule:run` every minute
// (Windows Task Scheduler or cron), or schedule `php artisan abss:backup` directly.
Schedule::command('abss:backup')->dailyAt('02:00')->timezone(config('booking.timezone'))->withoutOverlapping();

// CR-07: appointment reminders.
Schedule::command('abss:send-reminders')->everyFifteenMinutes()->withoutOverlapping();
