<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('app:cleanup-temp-files')->dailyAt('02:30')->timezone('Asia/Jakarta');
Schedule::command('queue:prune-failed --hours=168')->dailyAt('03:00')->timezone('Asia/Jakarta');
Schedule::command('queue:prune-batches --hours=168')->dailyAt('03:15')->timezone('Asia/Jakarta');
Schedule::command('auth:clear-resets')->dailyAt('03:30')->timezone('Asia/Jakarta');
