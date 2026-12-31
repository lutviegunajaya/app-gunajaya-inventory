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

    public function handle(\App\Services\AuditLogService $auditLog): void
    {
        if (self::isInMaintenanceWindow()) {
            return;
        }

        $staleThreshold = now('Asia/Jakarta')->subMinutes(30);

        $stores = Store::query()
            ->where('is_active', true)
            ->whereIn('sync_mode', ['api_active', 'hybrid_fallback'])
            ->whereIn('platform', ['shopee', 'tiktok'])
            ->where(function ($q) use ($staleThreshold) {
                $q->whereNull('last_synced_at')
                    ->orWhere('last_synced_at', '<=', $staleThreshold);
            })
            ->get();

        foreach ($stores as $store) {
            $lock = \Illuminate\Support\Facades\Cache::lock("marketplace-poll-store-{$store->id}", 300);
            if (! $lock->get()) {
                continue;
            }

            try {
                $pendingOrders = \App\Models\Order::query()
                    ->where('store_id', $store->id)
                    ->whereIn('status_pesanan', ['sedang_diproses', 'sedang_dikirim'])
                    ->where(function ($q) {
                        $q->whereNull('no_resi')->orWhere('no_resi', '');
                    })
                    ->orderByDesc('id')
                    ->limit(50)
                    ->get(['id', 'no_pesanan']);

                foreach ($pendingOrders as $order) {
                    SyncMarketplaceOrderJob::dispatch($store->id, $order->no_pesanan);
                    SyncMarketplaceTrackingJob::dispatch($store->id, $order->no_pesanan);
                }

                $store->update(['last_synced_at' => now('Asia/Jakarta')]);
            } catch (\Throwable $e) {
                $auditLog->log(
                    action: 'marketplace_poll_failed',
                    tableName: 'stores',
                    recordId: $store->id,
                    oldValues: null,
                    newValues: ['error' => mb_substr($e->getMessage(), 0, 300)],
                    reason: 'WH-POLL: Gagal polling fallback order/resi marketplace',
                );
            } finally {
                $lock->release();
            }
        }
    }
}
