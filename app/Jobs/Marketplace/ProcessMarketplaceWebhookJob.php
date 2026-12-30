<?php

namespace App\Jobs\Marketplace;

use App\Models\MarketplaceWebhookLog;
use App\Models\Store;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessMarketplaceWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $webhookLogId,
        public readonly array $payload,
    ) {}

    public function handle(): void
    {
        $log = MarketplaceWebhookLog::find($this->webhookLogId);
        if (! $log || $log->status === 'processed') {
            return;
        }

        try {
            $store = $log->store_id
                ? Store::find($log->store_id)
                : $this->resolveStore($log->provider, $this->payload);

            if (! $store || $store->sync_mode !== 'api_active') {
                $log->update([
                    'status' => 'ignored',
                    'processed_at' => now('Asia/Jakarta'),
                ]);

                return;
            }

            $orderSn = $this->extractOrderSn($log->provider, $this->payload);
            if ($orderSn !== null) {
                SyncMarketplaceOrderJob::dispatch($store->id, $orderSn);

                if ($this->isTrackingOrShippingEvent($log->provider, $log->event_code)) {
                    SyncMarketplaceTrackingJob::dispatch($store->id, $orderSn);
                }
            }

            $log->update([
                'store_id' => $store->id,
                'status' => 'processed',
                'processed_at' => now('Asia/Jakarta'),
            ]);
        } catch (Throwable $e) {
            $log->update([
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 500),
            ]);

            throw $e;
        }
    }

    private function resolveStore(string $provider, array $payload): ?Store
    {
        $externalShopId = $payload['shop_id'] ?? null;
        if (! $externalShopId) {
            return null;
        }

        return Store::query()
            ->where('platform', $provider)
            ->where('external_shop_id', (string) $externalShopId)
            ->first();
    }

    private function extractOrderSn(string $provider, array $payload): ?string
    {
        $orderSn = $payload['data']['ordersn']
            ?? $payload['data']['order_sn']
            ?? $payload['data']['order_id']
            ?? $payload['ordersn']
            ?? $payload['order_id']
            ?? null;

        return $orderSn !== null ? (string) $orderSn : null;
    }

    private function isTrackingOrShippingEvent(string $provider, ?string $eventCode): bool
    {
        if ($provider === 'shopee') {
            return in_array($eventCode, ['4', '15'], true);
        }

        return in_array($eventCode, ['PACKAGE_UPDATE', 'FULFILLMENT_STATUS_CHANGE', 'ORDER_STATUS_CHANGE'], true);
    }
}
