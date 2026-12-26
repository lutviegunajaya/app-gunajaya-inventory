<?php

namespace App\Services;

use App\Jobs\SyncAdSpendJob;
use App\Models\AdCost;
use App\Models\DailyStoreSummary;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdSyncService
{
    public function __construct(
        protected ProfitCalculatorService $profitCalculator,
        protected AuditLogService $auditLogService,
        protected SettingsService $settingsService,
    ) {}

    /**
     * Save or overwrite ad spend for (store_id, ad_date) and dispatch sync job.
     */
    public function saveAdCost(array $data, User $user, string $source = 'manual'): AdCost
    {
        $adCost = DB::transaction(function () use ($data, $user, $source) {
            $existing = AdCost::where('store_id', $data['store_id'])
                ->whereDate('ad_date', $data['ad_date'])
                ->lockForUpdate()
                ->first();

            $oldValues = $existing ? $existing->only([
                'spend', 'clicks', 'ad_orders', 'marketplace_reported_gmv', 'daily_budget_cap', 'source',
            ]) : null;

            if ($existing) {
                $existing->update([
                    'input_date' => now('Asia/Jakarta')->toDateString(),
                    'spend' => $data['spend'],
                    'clicks' => $data['clicks'] ?? $existing->clicks ?? 0,
                    'ad_orders' => $data['ad_orders'] ?? $existing->ad_orders ?? 0,
                    'marketplace_reported_gmv' => $data['marketplace_reported_gmv'] ?? $existing->marketplace_reported_gmv,
                    'daily_budget_cap' => $data['daily_budget_cap'] ?? $existing->daily_budget_cap,
                    'source' => $source,
                    'user_id' => $user->id,
                ]);
                $record = $existing->fresh();
            } else {
                $record = AdCost::create([
                    'store_id' => $data['store_id'],
                    'ad_date' => $data['ad_date'],
                    'input_date' => now('Asia/Jakarta')->toDateString(),
                    'spend' => $data['spend'],
                    'clicks' => $data['clicks'] ?? 0,
                    'ad_orders' => $data['ad_orders'] ?? 0,
                    'marketplace_reported_gmv' => $data['marketplace_reported_gmv'] ?? null,
                    'daily_budget_cap' => $data['daily_budget_cap'] ?? null,
                    'source' => $source,
                    'user_id' => $user->id,
                ]);
            }

            $this->auditLogService->log(
                $existing ? 'ad_cost_overwritten' : 'ad_cost_created',
                'ad_costs',
                $record->id,
                $oldValues,
                $record->only(['spend', 'clicks', 'ad_orders', 'marketplace_reported_gmv', 'source']),
                $data['reason'] ?? ($existing ? 'Timpa spend iklan tanggal ' . $data['ad_date'] : 'Input spend iklan'),
                $user->id
            );

            return $record;
        });

        SyncAdSpendJob::dispatch($adCost->store_id, $adCost->ad_date->toDateString());
        app(CacheInvalidationService::class)->invalidateAds();

        return $adCost;
    }

    /**
     * Proportionally allocate ad spend to all non-cancelled, non-returned orders on (store_id, ad_date).
     */
    public function syncToOrders(int $storeId, string $adDate): array
    {
        return DB::transaction(function () use ($storeId, $adDate) {
            $adCost = AdCost::where('store_id', $storeId)
                ->whereDate('ad_date', $adDate)
                ->first();

            $spend = $adCost ? (float) $adCost->spend : 0.0;

            $orders = Order::where('store_id', $storeId)
                ->whereDate('tanggal', $adDate)
                ->whereNotIn('status_pesanan', ['dibatalkan', 'retur'])
                ->lockForUpdate()
                ->get();

            $totalStoreGmv = (float) $orders->sum('total_jual');
            $updatedCount = 0;

            if ($totalStoreGmv > 0 && $adCost) {
                foreach ($orders as $order) {
                    $allocated = round(($spend / $totalStoreGmv) * (float) $order->total_jual);
                    $order->ad_cost_allocated = $allocated;
                    $order->is_ad_synced = true;

                    $calc = $this->profitCalculator->recalculateOrder(
                        $order,
                        (float) $order->total_jual,
                        (float) $order->total_hpp
                    );

                    $order->net_profit = $calc['net_profit'];
                    $order->margin_pct = $calc['margin_pct'];
                    $order->warning_type = $calc['warning_type'];
                    $order->save();
                    $updatedCount++;
                }
            }

            $this->updateDailySummary($storeId, $adDate, $spend, $orders);

            return [
                'store_id' => $storeId,
                'ad_date' => $adDate,
                'spend' => $spend,
                'total_gmv' => $totalStoreGmv,
                'updated_orders' => $updatedCount,
                'is_pure_deficit' => $totalStoreGmv <= 0 && $spend > 0,
            ];
        });
    }

    /**
     * Update or create DailyStoreSummary for (store_id, ad_date).
     */
    protected function updateDailySummary(int $storeId, string $adDate, float $spend, Collection $activeOrders): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('daily_store_summaries')) {
            return;
        }
        $allOrders = Order::where('store_id', $storeId)
            ->whereDate('order_date', $adDate)
            ->where('marketplace_status', '!=', 'dibatalkan')
            ->get();

        $returnOrders = $allOrders->where('marketplace_status', 'retur');
        $gmv = (float) $allOrders->sum('total_sales');
        $returnGmv = (float) $returnOrders->sum('total_sales');
        $netGmv = (float) $activeOrders->sum('total_sales');
        $totalHpp = (float) $activeOrders->sum('total_hpp');
        $platformFee = (float) $activeOrders->sum('platform_fee_amount');
        $fixedFee = (float) $activeOrders->sum('marketplace_fixed_fee_snapshot');
        $packingFee = (float) $activeOrders->sum('packing_fee_snapshot');
        $returnLoss = (float) $returnOrders->sum('return_loss_total');

        $netProfit = $netGmv > 0
            ? (float) $activeOrders->sum('net_profit') - $returnLoss
            : -$spend - $returnLoss;

        $provisionalDays = 20;
        $isFinal = Carbon::parse($adDate)->diffInDays(now('Asia/Jakarta')) > $provisionalDays;

        DB::table('daily_store_summaries')->updateOrInsert(
            ['store_id' => $storeId, 'summary_date' => $adDate],
            [
                'order_count' => $allOrders->count(),
                'gmv' => $gmv,
                'return_count' => $returnOrders->count(),
                'return_gmv' => $returnGmv,
                'net_gmv' => $netGmv,
                'total_hpp' => $totalHpp,
                'platform_fee' => $platformFee,
                'marketplace_fixed_fee' => $fixedFee,
                'packing_fee' => $packingFee,
                'ad_spend' => $spend,
                'return_loss' => $returnLoss,
                'net_profit' => round($netProfit, 2),
                'is_final' => $isFinal,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    /**
     * Preview proportional ad impact on orders before saving (Layar 43).
     */
    public function previewImpact(int $storeId, string $adDate, float $spend): array
    {
        $orders = Order::where('store_id', $storeId)
            ->whereDate('order_date', $adDate)
            ->whereNotIn('marketplace_status', [
                MarketplaceStatus::Dibatalkan->value,
                MarketplaceStatus::Retur->value,
            ])
            ->orderByDesc('total_sales')
            ->get();

        $totalGmv = (float) $orders->sum('total_sales');
        $adPct = $totalGmv > 0 ? round(($spend / $totalGmv) * 100, 2) : 0.0;

        $sample = null;
        if ($orders->isNotEmpty()) {
            $first = $orders->first();
            $beforeProfit = (float) $first->net_profit + (float) $first->ad_cost_allocated;
            $beforeMargin = (float) $first->total_sales > 0
                ? round(($beforeProfit / (float) $first->total_sales) * 100, 1)
                : 0.0;

            $allocated = $totalGmv > 0 ? round(($spend / $totalGmv) * (float) $first->total_sales) : 0.0;
            $afterProfit = $beforeProfit - $allocated;
            $afterMargin = (float) $first->total_sales > 0
                ? round(($afterProfit / (float) $first->total_sales) * 100, 1)
                : 0.0;

            $sample = [
                'order_no' => $first->order_no,
                'total_sales' => (float) $first->total_sales,
                'before_profit' => $beforeProfit,
                'before_margin' => $beforeMargin,
                'allocated_ad' => $allocated,
                'after_profit' => $afterProfit,
                'after_margin' => $afterMargin,
            ];
        }

        return [
            'order_count' => $orders->count(),
            'total_gmv' => $totalGmv,
            'spend' => $spend,
            'ad_pct' => $adPct,
            'is_pure_deficit' => $totalGmv <= 0 && $spend > 0,
            'sample_order' => $sample,
        ];
    }

    /**
     * Get recommendation label based on ROAS Real vs prima (9.09x) and BEP (4.17x) from settings.
     */
    public function getRecommendation(float $roasReal, float $primaRoas = 9.09, float $bepRoas = 4.17): string
    {
        if ($roasReal <= 0) {
            return 'Pertahankan';
        }
        if ($roasReal >= $primaRoas) {
            return 'Scale Up +15%';
        }
        if ($roasReal < $bepRoas) {
            return 'Cut Loss';
        }

        return 'Pertahankan';
    }
}
