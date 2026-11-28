<?php

use Illuminate\Support\Facades\Schedule;

/*
| Deletion concept (CLAUDE.md): rejected registrations after 30 days,
| login codes after 90 days. Models implement Prunable / MassPrunable.
| On the server: Plesk cron runs `php artisan schedule:run` every minute.
*/
Schedule::command('model:prune')->dailyAt('03:15');
