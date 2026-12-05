<?php

use Illuminate\Support\Facades\Schedule;

/*
| Deletion concept (CLAUDE.md, "Datenschutz"). On the server: Plesk cron runs
| `php artisan schedule:run` every minute.
|
| - model:prune: rejected registrations after 30 days, unanswered fanclub requests and
|   login codes after 90 days, change log entries after one year.
| - app:apply-retention: ticket data N months after the match (default 3),
|   personal details in the change log after 90 days, deploy database dumps
|   (shared/backups) after 30 days.
| - queue:prune-failed: failed jobs (may contain mail data) after 30 days.
| - Laravel log files: daily channel, LOG_DAILY_DAYS=14 (.env).
*/
/*
| Queue worker without a process manager (Plesk): started every minute, works
| until the queue is empty or ~50 s passed. Locally run `sail artisan queue:work`.
*/
Schedule::command('queue:work', ['--stop-when-empty', '--max-time' => 50, '--tries' => 3])
    ->everyMinute()->withoutOverlapping(5)->runInBackground()->environments(['staging', 'production']);

Schedule::command('model:prune')->dailyAt('03:15');
Schedule::command('app:apply-retention')->dailyAt('03:30');
Schedule::command('queue:prune-failed', ['--hours' => 720])->dailyAt('03:45');
Schedule::command('app:check-demo-plans')->dailyAt('08:00');
