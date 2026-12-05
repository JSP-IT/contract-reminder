<?php

use Illuminate\Support\Facades\Schedule;

// Runs once a day. Requires the Laravel scheduler: a cron entry "* * * * * php artisan schedule:run", or
// "php artisan schedule:work" (the "scheduler" service in docker-compose.yml). See the README.
Schedule::command('reminders:send')
    ->dailyAt(config('reminders.time'))
    ->withoutOverlapping(30);
