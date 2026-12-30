<?php

namespace App\Jobs\Marketplace;

use App\Models\Store;
use App\Services\Marketplace\ShopeeConnector;
use App\Services\Marketplace\TikTokShopConnector;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncMarketplaceOrderJob implements ShouldQueue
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

        if ($store->platform === 'shopee') {
            $shopee->getOrderDetail($store, [$this->orderSn]);
        } elseif ($store->platform === 'tiktok') {
            $tiktok->getOrderDetail($store, [$this->orderSn]);
        }

        $store->update(['last_synced_at' => now('Asia/Jakarta')]);
    }
}
