<?php

namespace App\Jobs\Marketplace;

use App\Models\Store;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PollMarketplaceFallbackOrdersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public static function isInMaintenanceWindow(?Carbon $now = null): bool
    {
        $tz = (string) config('marketplace.maintenance_window.timezone', 'Asia/Jakarta');
        $start = (string) config('marketplace.maintenance_window.start', '02:30');
        $end = (string) config('marketplace.maintenance_window.end', '03:45');

        $current = ($now ?? now($tz))->copy()->setTimezone($tz);
        $hhmm = $current->format('H:i');

        return $hhmm >= $start && $hhmm <= $end;
    }

    public function handle(): void
    {
        if (self::isInMaintenanceWindow()) {
            return;
        }

        $staleThreshold = now('Asia/Jakarta')->subMinutes(30);

        $stores = Store::query()
            ->where('is_active', true)
            ->where('sync_mode', 'api_active')
            ->whereIn('platform', ['shopee', 'tiktok'])
            ->where(function ($q) use ($staleThreshold) {
                $q->whereNull('last_synced_at')
                    ->orWhere('last_synced_at', '<=', $staleThreshold);
            })
            ->get();

        foreach ($stores as $store) {
            $store->update(['last_synced_at' => now('Asia/Jakarta')]);
        }
    }
}
