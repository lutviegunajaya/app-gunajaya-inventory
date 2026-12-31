<?php

namespace App\Jobs\Marketplace;

use App\Models\Order;
use App\Models\Store;
use App\Services\Marketplace\MarketplaceStatusMapper;
use App\Services\Marketplace\OrderSyncGuard;
use App\Services\Marketplace\ShopeeConnector;
use App\Services\Marketplace\TikTokShopConnector;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncMarketplaceTrackingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $storeId,
        public readonly string $orderSn,
    ) {}

    public function handle(ShopeeConnector $shopee, TikTokShopConnector $tiktok, ?MarketplaceStatusMapper $statusMapper = null, ?OrderSyncGuard $syncGuard = null): void
    {
        $statusMapper ??= app(MarketplaceStatusMapper::class);
        $syncGuard ??= app(OrderSyncGuard::class);
        $store = Store::find($this->storeId);
        if (! $store || ! $store->is_active || ! in_array($store->sync_mode, ['api_active', 'hybrid_fallback'], true)) {
            return;
        }

        $tracking = match ($store->platform) {
            'shopee' => $shopee->getTrackingInfo($store, $this->orderSn),
            'tiktok' => $tiktok->getTrackingInfo($store, $this->orderSn),
            default => [],
        };

        $order = Order::query()
            ->where('store_id', $store->id)
            ->where('no_pesanan', $this->orderSn)
            ->first();

        if (! $order) {
            return;
        }

        $noResi = (string) (
            $tracking['response']['tracking_number']
            ?? $tracking['response']['tracking_info'][0]['tracking_number']
            ?? $tracking['data']['tracking_number']
            ?? $tracking['data']['tracking'][0]['tracking_number']
            ?? ''
        );

        $logisticsStatus = (string) (
            $tracking['response']['logistics_status']
            ?? $tracking['data']['status']
            ?? ''
        );

        $updates = ['last_webhook_at' => now('Asia/Jakarta')];
        if ($noResi !== '') {
            $updates['no_resi'] = $noResi;
        }
        if ($logisticsStatus !== '') {
            $mapped = $statusMapper->map($logisticsStatus, $order->id, $store->platform);
            $updates['marketplace_status'] = $mapped['marketplace_status'];

            if (! $mapped['is_unknown'] && $mapped['status_pesanan'] !== null) {
                if (! in_array($order->status_pesanan, ['dibatalkan', 'retur'], true)) {
                    $updates['status_pesanan'] = $mapped['status_pesanan'];
                    if ($mapped['is_rts']) {
                        $now = now();
                        $updates['rts_flag'] = true;
                        $updates['rts_detected_at'] = $order->rts_detected_at ?? $now;
                        $updates['rts_followup_status'] = $order->rts_followup_status ?? 'pending_followup';
                    }
                }
            }
        }

        if (count($updates) > 1) {
            $incomingStatus = $updates['status_pesanan'] ?? null;
            $incomingResi = $updates['no_resi'] ?? null;
            if (! $syncGuard->shouldIgnoreSyncUpdate($order, $store, $incomingStatus, $incomingResi, 'polling', now('Asia/Jakarta'))) {
                $updates['last_updated_source'] = 'polling';
                $updates['last_source_updated_at'] = now('Asia/Jakarta');
                $order->update($updates);
            }
        }
    }
}
