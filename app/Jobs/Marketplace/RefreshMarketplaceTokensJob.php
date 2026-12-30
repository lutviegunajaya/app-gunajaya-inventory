<?php

namespace App\Jobs\Marketplace;

use App\Models\AuditLog;
use App\Models\Store;
use App\Services\Marketplace\ShopeeConnector;
use App\Services\Marketplace\TikTokShopConnector;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class RefreshMarketplaceTokensJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(ShopeeConnector $shopee, TikTokShopConnector $tiktok): void
    {
        $now = now('Asia/Jakarta');
        $warningDays = (int) config('marketplace.auth_expire_warning_days', 14);
        $warningThreshold = $now->copy()->addDays($warningDays);

        $stores = Store::query()
            ->where('is_active', true)
            ->whereIn('sync_mode', ['api_active', 'hybrid_fallback'])
            ->whereIn('platform', ['shopee', 'tiktok'])
            ->get();

        foreach ($stores as $store) {
            if ($store->auth_expire_at !== null && $store->auth_expire_at->lessThanOrEqualTo($warningThreshold)) {
                Log::warning('Marketplace store authorization expiring within H-14 window', [
                    'store_id' => $store->id,
                    'store_name' => $store->name,
                    'platform' => $store->platform,
                    'auth_expire_at' => $store->auth_expire_at->toIso8601String(),
                ]);

                if ($store->sync_status !== 'auth_expiring') {
                    $store->update(['sync_status' => 'auth_expiring']);
                }
            }

            $needsRefresh = $store->access_token_expires_at === null
                || $store->access_token_expires_at->lessThanOrEqualTo($now->copy()->addMinutes(45));

            if (! $needsRefresh) {
                continue;
            }

            try {
                if ($store->platform === 'shopee') {
                    $shopee->refreshToken($store);
                } elseif ($store->platform === 'tiktok') {
                    $tiktok->refreshToken($store);
                }
            } catch (Throwable $e) {
                Log::error('WH-Token-Refresh: gagal refresh token marketplace', [
                    'store_id' => $store->id,
                    'platform' => $store->platform,
                    'error' => Str::limit($e->getMessage(), 200),
                ]);

                AuditLog::create([
                    'user_id' => null,
                    'action' => 'store_token_refresh_failed',
                    'table_name' => 'stores',
                    'record_id' => $store->id,
                    'new_values' => [
                        'platform' => $store->platform,
                        'error' => Str::limit($e->getMessage(), 200),
                    ],
                ]);

                $store->update(['sync_status' => 'token_error']);
            }
        }
    }
}
