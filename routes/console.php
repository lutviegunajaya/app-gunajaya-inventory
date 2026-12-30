<?php

use App\Jobs\Marketplace\PollMarketplaceFallbackOrdersJob;
use App\Jobs\Marketplace\RefreshMarketplaceTokensJob;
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

Schedule::job(new RefreshMarketplaceTokensJob)
    ->everyTwoHours()
    ->timezone('Asia/Jakarta')
    ->skip(fn () => PollMarketplaceFallbackOrdersJob::isInMaintenanceWindow());

Schedule::job(new PollMarketplaceFallbackOrdersJob)
    ->everyFifteenMinutes()
    ->timezone('Asia/Jakarta')
    ->skip(fn () => PollMarketplaceFallbackOrdersJob::isInMaintenanceWindow());

Schedule::command('marketplace:cleanup-labels')
    ->dailyAt('04:00')
    ->timezone('Asia/Jakarta');
