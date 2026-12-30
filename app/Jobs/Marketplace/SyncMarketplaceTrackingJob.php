<?php

namespace App\Jobs\Marketplace;

use App\Models\Order;
use App\Models\Store;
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

    public function handle(ShopeeConnector $shopee, TikTokShopConnector $tiktok): void
    {
        $store = Store::find($this->storeId);
        if (! $store || ! $store->is_active || $store->sync_mode !== 'api_active') {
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

        $logisticsStatus = (string) ($tracking['response']['logistics_status'] ?? $tracking['data']['status'] ?? '');
        if ($logisticsStatus !== '') {
            $order->update([
                'marketplace_status' => $logisticsStatus,
                'last_webhook_at' => now('Asia/Jakarta'),
            ]);
        }
    }
}
