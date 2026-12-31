<?php

namespace App\Jobs\Marketplace;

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

class SyncMarketplaceOrderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $storeId,
        public readonly string $orderSn,
    ) {}

    public function handle(
        ShopeeConnector $shopee,
        TikTokShopConnector $tiktok,
        \App\Services\OrderUpsertService $upsertService,
        ?MarketplaceStatusMapper $statusMapper = null,
        ?OrderSyncGuard $syncGuard = null,
    ): void {
        $statusMapper ??= app(MarketplaceStatusMapper::class);
        $syncGuard ??= app(OrderSyncGuard::class);
        $store = Store::find($this->storeId);
        if (! $store || ! $store->is_active || ! in_array($store->sync_mode, ['api_active', 'hybrid_fallback'], true)) {
            return;
        }

        $payload = match ($store->platform) {
            'shopee' => $shopee->getOrderDetail($store, [$this->orderSn]),
            'tiktok' => $tiktok->getOrderDetail($store, [$this->orderSn]),
            default => [],
        };

        $normalized = $this->normalizeOrderDetail($store->platform, $payload);
        if ($normalized !== []) {
            $existing = \App\Models\Order::query()
                ->where('store_id', $store->id)
                ->where('no_pesanan', $this->orderSn)
                ->first();

            if ($existing) {
                $updates = array_filter([
                    'no_resi' => $normalized['no_resi'] ?? null,
                    'last_webhook_at' => now('Asia/Jakarta'),
                ], fn ($v) => $v !== null && $v !== '');

                $mapped = $statusMapper->map(
                    $normalized['marketplace_status'] ?? null,
                    $existing->id,
                    $store->platform,
                );

                if ($mapped['marketplace_status'] !== null) {
                    $updates['marketplace_status'] = $mapped['marketplace_status'];

                    if (! $mapped['is_unknown'] && $mapped['status_pesanan'] !== null) {
                        if ($statusMapper->isCancellationStatus($mapped['marketplace_status'])) {
                            $updates['last_updated_source'] = 'api';
                            $updates['last_source_updated_at'] = now('Asia/Jakarta');
                            $actorId = (int) ($existing->cs_id ?? $store->pic_user_id ?? 1);
                            $cancelUpdates = \Illuminate\Support\Arr::except($updates, ['last_webhook_at']);
                            $upsertService->handleMarketplaceCancellation($existing, $cancelUpdates, $actorId, 'api_poll');
                            $store->update(['last_synced_at' => now('Asia/Jakarta')]);

                            return;
                        }

                        if (! in_array($existing->status_pesanan, ['dibatalkan', 'retur'], true)) {
                            $updates['status_pesanan'] = $mapped['status_pesanan'];
                            if ($mapped['is_rts']) {
                                $now = now();
                                $updates['rts_flag'] = true;
                                $updates['rts_detected_at'] = $existing->rts_detected_at ?? $now;
                                $updates['rts_followup_status'] = $existing->rts_followup_status ?? 'pending_followup';
                            }
                        }
                    }
                }

                if ($updates !== []) {
                    $incomingStatus = $updates['status_pesanan'] ?? null;
                    $incomingResi = $updates['no_resi'] ?? null;
                    if (! $syncGuard->shouldIgnoreSyncUpdate($existing, $store, $incomingStatus, $incomingResi, 'api', now('Asia/Jakarta'))) {
                        $updates['last_updated_source'] = 'api';
                        $updates['last_source_updated_at'] = now('Asia/Jakarta');
                        $existing->update($updates);
                    }
                }
            } elseif (! empty($normalized['items'])) {
                $upsertService->upsertOrder(array_merge([
                    'store_id' => $store->id,
                    'no_pesanan' => $this->orderSn,
                    'data_source' => 'api_poll',
                ], $normalized), 0);
            }
        }

        $store->update(['last_synced_at' => now('Asia/Jakarta')]);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeOrderDetail(string $platform, array $payload): array
    {
        if ($platform === 'shopee') {
            $order = $payload['response']['order_list'][0] ?? null;
            if (! is_array($order)) {
                return [];
            }

            $noResi = $order['tracking_no']
                ?? $order['package_list'][0]['tracking_number']
                ?? null;

            return [
                'no_resi' => $noResi ? (string) $noResi : null,
                'marketplace_status' => isset($order['order_status']) ? (string) $order['order_status'] : null,
                'nama_penerima' => isset($order['recipient_address']['name']) ? (string) $order['recipient_address']['name'] : null,
            ];
        }

        if ($platform === 'tiktok') {
            $order = $payload['data']['orders'][0] ?? null;
            if (! is_array($order)) {
                return [];
            }

            $noResi = $order['tracking_number']
                ?? $order['packages'][0]['tracking_number']
                ?? null;

            return [
                'no_resi' => $noResi ? (string) $noResi : null,
                'marketplace_status' => isset($order['status']) ? (string) $order['status'] : null,
                'nama_penerima' => isset($order['recipient_address']['name']) ? (string) $order['recipient_address']['name'] : null,
            ];
        }

        return [];
    }
}
