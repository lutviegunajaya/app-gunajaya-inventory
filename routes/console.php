<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('app:cleanup-temp-files')->dailyAt('02:30');
Schedule::command('queue:prune-failed --hours=168')->dailyAt('03:00');
Schedule::command('queue:prune-batches --hours=168')->dailyAt('03:15');
Schedule::command('auth:clear-resets')->dailyAt('03:30');
