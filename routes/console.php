<?php

use App\Models\Setting;
use Illuminate\Support\Facades\Schedule;

/*
| Automated operations (Africa/Nairobi). Run `php artisan schedule:work` or a
| cron entry for `php artisan schedule:run` every minute, plus a queue worker
| (`php artisan queue:work`) for emails and report delivery.
*/

$setting = function (string $key, string $default): string {
    try {
        return (string) Setting::get($key, $default);
    } catch (Throwable) {
        return $default; // database not available yet (e.g. during install)
    }
};

Schedule::command('ksg:lock-records')->everyFifteenMinutes()->withoutOverlapping();

Schedule::command('ksg:catering-reminders')
    ->dailyAt($setting('reminders.catering_time', '19:00'))
    ->timezone('Africa/Nairobi')
    ->withoutOverlapping();

Schedule::command('ksg:missing-submissions')
    ->dailyAt($setting('records.deadline_time', '08:00'))
    ->timezone('Africa/Nairobi');

// Report schedules (including the default 08:00 daily reports) are stored in
// the database and checked every minute.
Schedule::command('ksg:run-report-schedules')->everyMinute()->withoutOverlapping();

Schedule::command('queue:prune-failed --hours=720')->daily();
