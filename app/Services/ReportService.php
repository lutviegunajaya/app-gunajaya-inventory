<?php

namespace App\Services;

use App\Models\AdCost;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class ReportService
{
    public function __construct(
        protected PricingService $pricingService,
        protected SpreadsheetService $spreadsheetService,
        protected AuditLogService $auditLogService,
        protected CacheInvalidationService $cacheInvalidation,
    ) {}

    /**
     * Resolve date range from period presets or explicit dates (WIB).
     *
     * @return array{period: string, date_from: string, date_to: string, label: string}
     */
    public function resolveDateRange(?string $period, ?string $dateFrom, ?string $dateTo): array
    {
        $nowWib = Carbon::now('Asia/Jakarta');
        $effectivePeriod = $period ?: ($dateFrom && $dateTo ? 'custom' : 'month');

        if ($effectivePeriod === 'today') {
            $from = $nowWib->copy()->startOfDay();
            $to = $nowWib->copy()->endOfDay();
        } elseif ($effectivePeriod === 'week') {
            $from = $nowWib->copy()->startOfWeek(Carbon::MONDAY);
            $to = $nowWib->copy();
        } elseif ($effectivePeriod === 'month') {
            $from = $nowWib->copy()->startOfMonth();
            $to = $nowWib->copy();
        } else {
            $from = $dateFrom
                ? Carbon::parse($dateFrom, 'Asia/Jakarta')->startOfDay()
                : $nowWib->copy()->startOfMonth();
            $to = $dateTo
                ? Carbon::parse($dateTo, 'Asia/Jakarta')->endOfDay()
                : $nowWib->copy();

            if ($to->lt($from)) {
                $to = $from->copy();
            }
        }

        $fromStr = $from->toDateString();
        $toStr = $to->toDateString();

        return [
            'period' => $effectivePeriod,
            'date_from' => $fromStr,
            'date_to' => $toStr,
            'label' => $this->formatDateRangeLabel($fromStr, $toStr),
        ];
    }

    public function formatDateRangeLabel(string $dateFrom, string $dateTo): string
    {
        $from = Carbon::parse($dateFrom, 'Asia/Jakarta')->locale('id');
        $to = Carbon::parse($dateTo, 'Asia/Jakarta')->locale('id');

        if ($dateFrom === $dateTo) {
            return $to->translatedFormat('j M Y');
        }

        if ($from->year === $to->year && $from->month === $to->month) {
            return $from->format('j').' sampai '.$to->translatedFormat('j M Y');
        }

        return $from->translatedFormat('j M Y').' sampai '.$to->translatedFormat('j M Y');
    }

    /**
     * Aggregate financial & operational metrics per store and overall for a given date range.
     *
     * @param  list<int>|null  $storeIds
     * @return array{
     *     totals: array<string, mixed>,
     *     by_store: list<array<string, mixed>>,
     *     by_platform: list<array<string, mixed>>,
     *     return_by_reason: list<array<string, mixed>>,
     *     zero_sales_ad_days: list<array<string, mixed>>,
     *     orders: Collection<int, Order>,
     *     is_final: bool,
     *     provisional_days: int
     * }
     */
    public function aggregatePeriodFinancials(string $dateFrom, string $dateTo, ?array $storeIds = null): array
    {
        $provisionalDays = (int) \App\Models\AppSetting::getValue('return_provisional_days', 20);
        $cutoffProvisional = Carbon::now('Asia/Jakarta')->subDays($provisionalDays)->startOfDay();
        $dateToCarbon = Carbon::parse($dateTo, 'Asia/Jakarta')->startOfDay();
        $withinProvisionalWindow = $dateToCarbon->greaterThanOrEqualTo($cutoffProvisional);

        $storesQuery = Store::query()
            ->with(['userStores.user:id,name,role'])
            ->orderBy('name');

        if ($storeIds !== null) {
            if ($storeIds === []) {
                $stores = collect();
            } else {
                $stores = $storesQuery->whereIn('id', $storeIds)->get();
            }
        } else {
            $stores = $storesQuery->where('is_active', true)->get();
        }

        $ordersQuery = Order::query()
            ->with(['store:id,name,platform', 'cs:id,name', 'orderReturn'])
            ->whereDate('tanggal', '>=', $dateFrom)
            ->whereDate('tanggal', '<=', $dateTo)
            ->where('status_pesanan', '!=', 'dibatalkan');

        if ($storeIds !== null) {
            if ($storeIds === []) {
                $orders = collect();
            } else {
                $orders = $ordersQuery->whereIn('store_id', $storeIds)->get();
            }
        } else {
            $orders = $ordersQuery->get();
        }

        $adCostsQuery = AdCost::query()
            ->whereDate('ad_date', '>=', $dateFrom)
            ->whereDate('ad_date', '<=', $dateTo);

        if ($storeIds !== null) {
            if ($storeIds === []) {
                $adCosts = collect();
            } else {
                $adCosts = $adCostsQuery->whereIn('store_id', $storeIds)->get();
            }
        } else {
            $adCosts = $adCostsQuery->get();
        }

        // Ensure any store present in orders/adCosts (even if soft-inactive) is represented
        $storeMap = $stores->keyBy('id');
        $extraStoreIds = $orders->pluck('store_id')
            ->merge($adCosts->pluck('store_id'))
            ->unique()
            ->diff($storeMap->keys());

        if ($extraStoreIds->isNotEmpty()) {
            $extraStores = Store::withTrashed()
                ->with(['userStores.user:id,name,role'])
                ->whereIn('id', $extraStoreIds)
                ->get();
            foreach ($extraStores as $extra) {
                $storeMap->put($extra->id, $extra);
            }
        }

        // Map CS & Operator Iklan per store
        $csByStore = [];
        $adsOpByStore = [];
        foreach ($storeMap as $store) {
            foreach ($store->userStores as $us) {
                if ($us->role_context === 'cs' && $us->user) {
                    $csByStore[$store->id] = $us->user;
                } elseif ($us->role_context === 'operator_iklan' && $us->user) {
                    $adsOpByStore[$store->id] = $us->user;
                }
            }
        }

        // Group orders and ad_costs by store & date to compute exact ad sync & pure deficit
        $storeOrderGroups = $orders->groupBy('store_id');
        $storeAdGroups = $adCosts->groupBy('store_id');

        $byStore = [];
        $zeroSalesAdDays = [];

        $totals = [
            'order_count' => 0,
            'non_return_order_count' => 0,
            'return_count' => 0,
            'completed_count' => 0,
            'in_transit_count' => 0,
            'gmv' => 0.0,
            'return_gmv' => 0.0,
            'net_gmv' => 0.0,
            'total_hpp' => 0.0,
            'platform_fee' => 0.0,
            'marketplace_fixed_fee' => 0.0,
            'packing_fee' => 0.0,
            'ad_spend' => 0.0,
            'unallocated_ad_deficit' => 0.0,
            'return_loss' => 0.0,
            'return_hpp_loss' => 0.0,
            'return_packing_loss' => 0.0,
            'return_shipping_loss' => 0.0,
            'seller_shipping_cost_total' => 0.0,
            'missing_shipping_cost_count' => 0,
            'profit_completed' => 0.0,
            'profit_in_transit' => 0.0,
            'net_profit' => 0.0,
            'margin_pct' => 0.0,
            'return_ratio_pct' => 0.0,
            'roas_real' => null,
            'has_open_orders' => false,
            'has_missing_shipping' => false,
        ];

        $platformAgg = [
            'shopee' => ['platform' => 'shopee', 'label' => 'Shopee', 'net_gmv' => 0.0, 'net_profit' => 0.0, 'order_count' => 0],
            'tiktok_shop' => ['platform' => 'tiktok_shop', 'label' => 'TikTok Shop', 'net_gmv' => 0.0, 'net_profit' => 0.0, 'order_count' => 0],
            'other' => ['platform' => 'other', 'label' => 'Lainnya', 'net_gmv' => 0.0, 'net_profit' => 0.0, 'order_count' => 0],
        ];

        foreach ($storeMap as $storeId => $store) {
            /** @var Collection<int, Order> $sOrders */
            $sOrders = $storeOrderGroups->get($storeId, collect());
            /** @var Collection<int, AdCost> $sAdCosts */
            $sAdCosts = $storeAdGroups->get($storeId, collect());

            $fee = $this->pricingService->getActiveFeeSetting($storeId);
            $returnBenchmarkPct = (float) $fee->return_benchmark_pct;
            $adBenchmarkPct = (float) $fee->ad_benchmark_pct;
            $targetMarginPct = (float) $fee->target_margin_pct;

            $orderCount = $sOrders->count();
            $returnCount = 0;
            $completedCount = 0;
            $inTransitCount = 0;
            $nonReturnCount = 0;

            $gmv = 0.0;
            $returnGmv = 0.0;
            $netGmv = 0.0;
            $totalHpp = 0.0;
            $platformFee = 0.0;
            $marketplaceFixedFee = 0.0;
            $packingFee = 0.0;
            $returnLoss = 0.0;
            $returnHppLoss = 0.0;
            $returnPackingLoss = 0.0;
            $returnShippingLoss = 0.0;
            $missingShippingCount = 0;
            $profitCompleted = 0.0;
            $profitInTransit = 0.0;
            $netProfitOrders = 0.0;

            $allocatedByDate = [];
            $activeGmvByDate = [];

            foreach ($sOrders as $order) {
                $dateKey = $order->tanggal?->toDateString() ?? $dateFrom;
                $totalJual = (float) $order->total_jual;
                $gmv += $totalJual;
                $allocatedByDate[$dateKey] = ($allocatedByDate[$dateKey] ?? 0.0) + (float) $order->ad_cost_allocated;

                if ($order->status_pesanan === 'retur') {
                    $returnCount++;
                    $returnGmv += $totalJual;
                    $returnLoss += (float) $order->return_loss_total;
                    if (! $order->refund_fixed_fee_snapshot) {
                        $marketplaceFixedFee += (float) $order->marketplace_fixed_fee_snapshot;
                    }
                    if ($order->orderReturn) {
                        $returnHppLoss += (float) $order->orderReturn->hpp_loss;
                        $returnPackingLoss += (float) $order->orderReturn->packing_loss;
                        $returnShippingLoss += (float) $order->orderReturn->shipping_loss;
                        if ($order->orderReturn->is_shipping_cost_missing) {
                            $missingShippingCount++;
                        }
                    }
                    $netProfitOrders += (float) $order->net_profit;
                } else {
                    $nonReturnCount++;
                    $netGmv += $totalJual;
                    $activeGmvByDate[$dateKey] = ($activeGmvByDate[$dateKey] ?? 0.0) + $totalJual;
                    $totalHpp += (float) $order->total_hpp;
                    $platformFee += (float) $order->platform_fee_amount;
                    $marketplaceFixedFee += (float) $order->marketplace_fixed_fee_snapshot;
                    $packingFee += (float) $order->packing_fee_snapshot;
                    $netProfitOrders += (float) $order->net_profit;

                    if ($order->status_pesanan === 'pesanan_selesai') {
                        $completedCount++;
                        $profitCompleted += (float) $order->net_profit;
                    } else {
                        $inTransitCount++;
                        $profitInTransit += (float) $order->net_profit;
                    }
                }
            }

            // Aggregate ad spend & pure deficit per date for this store
            $adSpendByDate = [];
            $clicks = 0;
            $adOrders = 0;
            foreach ($sAdCosts as $adCost) {
                $adDateKey = $adCost->ad_date?->toDateString() ?? $dateFrom;
                $adSpendByDate[$adDateKey] = ($adSpendByDate[$adDateKey] ?? 0.0) + (float) $adCost->spend;
                $clicks += (int) $adCost->clicks;
                $adOrders += (int) $adCost->ad_orders;
            }

            $allDates = collect(array_keys($allocatedByDate))
                ->merge(array_keys($adSpendByDate))
                ->unique();

            $storeAdSpend = 0.0;
            $storeUnallocatedDeficit = 0.0;

            foreach ($allDates as $dKey) {
                $spend = $adSpendByDate[$dKey] ?? 0.0;
                $allocated = $allocatedByDate[$dKey] ?? 0.0;
                $activeGmv = $activeGmvByDate[$dKey] ?? 0.0;

                $unallocated = max(0.0, $spend - $allocated);
                $effective = max($spend, $allocated);

                $storeAdSpend += $effective;
                $storeUnallocatedDeficit += $unallocated;

                if ($spend > 0 && $activeGmv <= 0) {
                    $zeroSalesAdDays[] = [
                        'store_id' => $storeId,
                        'store_name' => $store->name,
                        'ad_date' => $dKey,
                        'spend' => round($spend, 2),
                    ];
                }
            }

            $storeNetProfit = round($netProfitOrders - $storeUnallocatedDeficit, 2);
            $storeMarginPct = $netGmv > 0 ? round(($storeNetProfit / $netGmv) * 100, 1) : 0.0;
            $storeReturnRatioPct = $orderCount > 0 ? round(($returnCount / $orderCount) * 100, 1) : 0.0;
            $storeRoasReal = $storeAdSpend > 0 ? round($netGmv / $storeAdSpend, 2) : null;

            $returnBenchmarkAmount = round($gmv * ($returnBenchmarkPct / 100), 2);
            $returnRealizationPct = $gmv > 0 ? round(($returnLoss / $gmv) * 100, 1) : 0.0;
            $adBenchmarkAmount = round($netGmv * ($adBenchmarkPct / 100), 2);
            $adDiffVsBenchmark = round($storeAdSpend - $adBenchmarkAmount, 2);

            $targetPrima = $adBenchmarkPct > 0 ? round(1 / ($adBenchmarkPct / 100), 2) : 9.09;
            $bepRoas = ($adBenchmarkPct + $targetMarginPct) > 0
                ? round(1 / (($adBenchmarkPct + $targetMarginPct) / 100), 2)
                : 4.17;

            $adDecision = 'none';
            if ($storeRoasReal !== null) {
                if ($storeRoasReal >= $targetPrima) {
                    $adDecision = 'scale';
                } elseif ($storeRoasReal >= $bepRoas) {
                    $adDecision = 'hold';
                } else {
                    $adDecision = 'cut';
                }
            } elseif ($storeAdSpend > 0) {
                $adDecision = 'cut';
            }

            $hasOpenOrders = $inTransitCount > 0;
            $hasMissingShipping = $missingShippingCount > 0;
            $isStoreFinal = ! $hasOpenOrders && ! $hasMissingShipping && ! $withinProvisionalWindow;

            $returnBenchmarkStatus = 'no_data';
            if ($gmv > 0 || $returnLoss > 0) {
                $returnBenchmarkStatus = $returnLoss > $returnBenchmarkAmount ? 'above' : 'below';
            }

            $adBenchmarkStatus = 'no_data';
            if ($storeAdSpend > 0 && $netGmv <= 0) {
                $adBenchmarkStatus = 'pure_deficit';
            } elseif ($storeAdSpend > 0) {
                $adBenchmarkStatus = $storeAdSpend > $adBenchmarkAmount ? 'above' : 'below';
            }

            $csUser = $csByStore[$storeId] ?? null;
            $adsOpUser = $adsOpByStore[$storeId] ?? null;

            $byStore[] = [
                'store_id' => $storeId,
                'store_name' => $store->name,
                'platform' => $store->platform,
                'cs_id' => $csUser?->id,
                'cs_name' => $csUser?->name ?? 'Belum ditugaskan',
                'operator_id' => $adsOpUser?->id,
                'operator_name' => $adsOpUser?->name ?? 'Belum ditugaskan',
                'order_count' => $orderCount,
                'non_return_order_count' => $nonReturnCount,
                'completed_count' => $completedCount,
                'in_transit_count' => $inTransitCount,
                'return_count' => $returnCount,
                'gmv' => round($gmv, 2),
                'return_gmv' => round($returnGmv, 2),
                'net_gmv' => round($netGmv, 2),
                'total_hpp' => round($totalHpp, 2),
                'platform_fee' => round($platformFee, 2),
                'marketplace_fixed_fee' => round($marketplaceFixedFee, 2),
                'packing_fee' => round($packingFee, 2),
                'ad_spend' => round($storeAdSpend, 2),
                'unallocated_ad_deficit' => round($storeUnallocatedDeficit, 2),
                'clicks' => $clicks,
                'ad_orders' => $adOrders,
                'return_loss' => round($returnLoss, 2),
                'return_hpp_loss' => round($returnHppLoss, 2),
                'return_packing_loss' => round($returnPackingLoss, 2),
                'return_shipping_loss' => round($returnShippingLoss, 2),
                'missing_shipping_cost_count' => $missingShippingCount,
                'profit_completed' => round($profitCompleted, 2),
                'profit_in_transit' => round($profitInTransit, 2),
                'net_profit' => $storeNetProfit,
                'margin_pct' => $storeMarginPct,
                'return_ratio_pct' => $storeReturnRatioPct,
                'roas_real' => $storeRoasReal,
                'ad_decision' => $adDecision,
                'return_benchmark_pct' => $returnBenchmarkPct,
                'return_realization_pct' => $returnRealizationPct,
                'return_benchmark_status' => $returnBenchmarkStatus,
                'ad_benchmark_pct' => $adBenchmarkPct,
                'ad_diff_vs_benchmark' => $adDiffVsBenchmark,
                'ad_benchmark_status' => $adBenchmarkStatus,
                'is_final' => $isStoreFinal,
            ];

            $totals['order_count'] += $orderCount;
            $totals['non_return_order_count'] += $nonReturnCount;
            $totals['return_count'] += $returnCount;
            $totals['completed_count'] += $completedCount;
            $totals['in_transit_count'] += $inTransitCount;
            $totals['gmv'] += $gmv;
            $totals['return_gmv'] += $returnGmv;
            $totals['net_gmv'] += $netGmv;
            $totals['total_hpp'] += $totalHpp;
            $totals['platform_fee'] += $platformFee;
            $totals['marketplace_fixed_fee'] += $marketplaceFixedFee;
            $totals['packing_fee'] += $packingFee;
            $totals['ad_spend'] += $storeAdSpend;
            $totals['unallocated_ad_deficit'] += $storeUnallocatedDeficit;
            $totals['return_loss'] += $returnLoss;
            $totals['return_hpp_loss'] += $returnHppLoss;
            $totals['return_packing_loss'] += $returnPackingLoss;
            $totals['return_shipping_loss'] += $returnShippingLoss;
            $totals['seller_shipping_cost_total'] += $returnShippingLoss;
            $totals['missing_shipping_cost_count'] += $missingShippingCount;
            $totals['profit_completed'] += $profitCompleted;
            $totals['profit_in_transit'] += $profitInTransit;
            $totals['net_profit'] += $storeNetProfit;
            $totals['has_open_orders'] = $totals['has_open_orders'] || $hasOpenOrders;
            $totals['has_missing_shipping'] = $totals['has_missing_shipping'] || $hasMissingShipping;

            $pKey = isset($platformAgg[$store->platform]) ? $store->platform : 'other';
            $platformAgg[$pKey]['net_gmv'] += $netGmv;
            $platformAgg[$pKey]['net_profit'] += $storeNetProfit;
            $platformAgg[$pKey]['order_count'] += $orderCount;
        }

        $totals['gmv'] = round($totals['gmv'], 2);
        $totals['return_gmv'] = round($totals['return_gmv'], 2);
        $totals['net_gmv'] = round($totals['net_gmv'], 2);
        $totals['total_hpp'] = round($totals['total_hpp'], 2);
        $totals['platform_fee'] = round($totals['platform_fee'], 2);
        $totals['marketplace_fixed_fee'] = round($totals['marketplace_fixed_fee'], 2);
        $totals['packing_fee'] = round($totals['packing_fee'], 2);
        $totals['ad_spend'] = round($totals['ad_spend'], 2);
        $totals['unallocated_ad_deficit'] = round($totals['unallocated_ad_deficit'], 2);
        $totals['return_loss'] = round($totals['return_loss'], 2);
        $totals['return_hpp_loss'] = round($totals['return_hpp_loss'], 2);
        $totals['return_packing_loss'] = round($totals['return_packing_loss'], 2);
        $totals['return_shipping_loss'] = round($totals['return_shipping_loss'], 2);
        $totals['seller_shipping_cost_total'] = round($totals['seller_shipping_cost_total'], 2);
        $totals['profit_completed'] = round($totals['profit_completed'], 2);
        $totals['profit_in_transit'] = round($totals['profit_in_transit'], 2);
        $totals['net_profit'] = round($totals['net_profit'], 2);
        $totals['margin_pct'] = $totals['net_gmv'] > 0
            ? round(($totals['net_profit'] / $totals['net_gmv']) * 100, 1)
            : 0.0;
        $totals['return_ratio_pct'] = $totals['order_count'] > 0
            ? round(($totals['return_count'] / $totals['order_count']) * 100, 1)
            : 0.0;
        $totals['roas_real'] = $totals['ad_spend'] > 0
            ? round($totals['net_gmv'] / $totals['ad_spend'], 2)
            : null;
        $totals['total_costs'] = round(
            $totals['platform_fee']
            + $totals['marketplace_fixed_fee']
            + $totals['packing_fee']
            + $totals['ad_spend']
            + $totals['return_loss'],
            2
        );

        // Return breakdown by reason
        $returnByReason = $orders
            ->where('status_pesanan', 'retur')
            ->filter(fn (Order $o) => $o->orderReturn !== null)
            ->groupBy(fn (Order $o) => $o->orderReturn->reason)
            ->map(function (Collection $group, string $reason) {
                $totalLoss = $group->sum(fn (Order $o) => (float) $o->return_loss_total);

                return [
                    'reason' => $reason,
                    'count' => $group->count(),
                    'total_loss' => round($totalLoss, 2),
                    'hpp_loss' => round($group->sum(fn (Order $o) => (float) ($o->orderReturn?->hpp_loss ?? 0)), 2),
                    'packing_loss' => round($group->sum(fn (Order $o) => (float) ($o->orderReturn?->packing_loss ?? 0)), 2),
                    'shipping_loss' => round($group->sum(fn (Order $o) => (float) ($o->orderReturn?->shipping_loss ?? 0)), 2),
                ];
            })
            ->sortByDesc('count')
            ->values()
            ->all();

        $byPlatform = collect($platformAgg)
            ->filter(fn ($row) => $row['platform'] !== 'other' || $row['order_count'] > 0 || $row['net_gmv'] > 0)
            ->map(fn ($row) => [
                'platform' => $row['platform'],
                'label' => $row['label'],
                'net_gmv' => round($row['net_gmv'], 2),
                'net_profit' => round($row['net_profit'], 2),
                'order_count' => $row['order_count'],
            ])
            ->values()
            ->all();

        $isPeriodFinal = ! $totals['has_open_orders'] && ! $totals['has_missing_shipping'] && ! $withinProvisionalWindow;

        return [
            'totals' => $totals,
            'by_store' => $byStore,
            'by_platform' => $byPlatform,
            'return_by_reason' => $returnByReason,
            'zero_sales_ad_days' => $zeroSalesAdDays,
            'orders' => $orders,
            'is_final' => $isPeriodFinal,
            'provisional_days' => $provisionalDays,
        ];
    }

    /**
     * Layar 19 — Laporan Toko CS.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getCsStoreReport(User $user, array $filters, bool $refresh = false): array
    {
        $version = $this->cacheInvalidation->versionSuffix([
            CacheInvalidationService::DOMAIN_ORDERS,
            CacheInvalidationService::DOMAIN_ADS,
        ]);
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $filterHash = md5((string) json_encode($filters));
        $cacheKey = "report:cs_store:{$user->id}:{$today}:{$filterHash}:{$version}";

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 600, fn () => $this->computeCsStoreReport($user, $filters));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function computeCsStoreReport(User $user, array $filters): array
    {
        $assignedStores = Store::query()
            ->accessibleBy($user)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'platform']);

        $assignedIds = $assignedStores->pluck('id')->map(fn ($id) => (int) $id)->all();

        $range = $this->resolveDateRange(
            null,
            $filters['date_from'] ?? null,
            $filters['date_to'] ?? null,
        );

        $selectedStoreId = $filters['store_id'] ?? 'all';
        $targetStoreIds = $assignedIds;
        if ($selectedStoreId !== 'all' && $selectedStoreId !== '' && is_numeric($selectedStoreId)) {
            $reqId = (int) $selectedStoreId;
            $targetStoreIds = in_array($reqId, $assignedIds, true) ? [$reqId] : [];
        }

        $agg = $this->aggregatePeriodFinancials($range['date_from'], $range['date_to'], $targetStoreIds);
        $globalFee = $this->pricingService->getActiveFeeSetting(null);

        // Sort stores by net_gmv desc
        $storesSummary = collect($agg['by_store'])
            ->sortByDesc('net_gmv')
            ->values()
            ->all();

        return [
            'summary' => [
                'net_gmv' => $agg['totals']['net_gmv'],
                'total_hpp' => $agg['totals']['total_hpp'],
                'profit_completed' => $agg['totals']['profit_completed'],
                'profit_in_transit' => $agg['totals']['profit_in_transit'],
                'return_ratio_pct' => $agg['totals']['return_ratio_pct'],
                'net_profit' => $agg['totals']['net_profit'],
                'order_count' => $agg['totals']['order_count'],
                'return_count' => $agg['totals']['return_count'],
                'seller_shipping_cost_total' => $agg['totals']['seller_shipping_cost_total'],
                'missing_shipping_cost_count' => $agg['totals']['missing_shipping_cost_count'],
                'is_final' => $agg['is_final'],
            ],
            'stores' => $storesSummary,
            'returnByReason' => $agg['return_by_reason'],
            'formulaParams' => [
                'platform_fee_pct' => (float) $globalFee->platform_fee_pct,
                'marketplace_fixed_fee' => (float) $globalFee->marketplace_fixed_fee,
                'packing_fee' => (float) $globalFee->packing_fee,
            ],
            'assignedStores' => $assignedStores,
            'filters' => [
                'store_id' => (string) $selectedStoreId,
                'date_from' => $range['date_from'],
                'date_to' => $range['date_to'],
                'date_label' => $range['label'],
            ],
        ];
    }

    /**
     * Ekspor Laporan Toko CS ke CSV/XLSX.
     *
     * @param  array<string, mixed>  $filters
     * @return array{content: string, filename: string, content_type: string}
     */
    public function exportCsStoreReport(User $user, array $filters, string $format = 'xlsx'): array
    {
        $report = $this->getCsStoreReport($user, $filters);
        $headers = [
            'Toko',
            'Platform',
            'Order',
            'Omzet Bersih (Rp)',
            'HPP (Rp)',
            'Rasio Retur (%)',
            'Spend Iklan (Rp)',
            'Kerugian Retur (Rp)',
            'Profit Bersih (Rp)',
            'Status Data',
            'Ongkir Retur Belum Diisi',
        ];

        $rows = array_map(static fn (array $row): array => [
            $row['store_name'],
            $row['platform'],
            (int) $row['order_count'],
            (int) round($row['net_gmv']),
            (int) round($row['total_hpp']),
            number_format((float) $row['return_ratio_pct'], 1, ',', ''),
            (int) round($row['ad_spend']),
            (int) round($row['return_loss']),
            (int) round($row['net_profit']),
            $row['is_final'] ? 'Final' : 'Sementara',
            (int) $row['missing_shipping_cost_count'],
        ], $report['stores']);

        $this->auditLogService->log(
            action: 'ekspor_laporan_toko',
            tableName: 'orders',
            recordId: null,
            oldValues: null,
            newValues: [
                'date_from' => $report['filters']['date_from'],
                'date_to' => $report['filters']['date_to'],
                'store_id' => $report['filters']['store_id'],
                'format' => $format,
            ],
            reason: 'Ekspor Laporan Toko CS',
            userId: $user->id,
        );

        return $this->buildSpreadsheetDownload(
            'laporan-toko-'.$report['filters']['date_from'].'-sd-'.$report['filters']['date_to'],
            $format,
            $headers,
            $rows
        );
    }

    /**
     * Layar 20 — Laporan Keuangan dan Audit (Admin).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getAdminFinancialAuditReport(array $filters, bool $refresh = false): array
    {
        $version = $this->cacheInvalidation->versionSuffix([
            CacheInvalidationService::DOMAIN_ORDERS,
            CacheInvalidationService::DOMAIN_STOCK,
            CacheInvalidationService::DOMAIN_ADS,
            CacheInvalidationService::DOMAIN_RECONCILIATION,
        ]);
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $filterHash = md5((string) json_encode($filters));
        $cacheKey = "report:admin_financial:{$today}:{$filterHash}:{$version}";

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 600, fn () => $this->computeAdminFinancialAuditReport($filters));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function computeAdminFinancialAuditReport(array $filters): array
    {
        $nowWib = Carbon::now('Asia/Jakarta');
        $month = $filters['month'] ?? null;
        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;

        if ($month && preg_match('/^(\d{4})-(\d{2})$/', $month)) {
            $mStart = Carbon::createFromFormat('Y-m', $month, 'Asia/Jakarta')->startOfMonth();
            $mEnd = $mStart->copy()->endOfMonth();
            if ($mEnd->gt($nowWib)) {
                $mEnd = $nowWib->copy();
            }
            $dateFrom = $mStart->toDateString();
            $dateTo = $mEnd->toDateString();
        } else {
            $range = $this->resolveDateRange(null, $dateFrom, $dateTo);
            $dateFrom = $range['date_from'];
            $dateTo = $range['date_to'];
            $month = Carbon::parse($dateFrom, 'Asia/Jakarta')->format('Y-m');
        }

        $agg = $this->aggregatePeriodFinancials($dateFrom, $dateTo, null);
        $globalFee = $this->pricingService->getActiveFeeSetting(null);

        // Audit logs query (both preview 8 rows + paginated full list)
        $auditBase = AuditLog::query()->with('user:id,name,role');

        if (! empty($filters['audit_user_id']) && $filters['audit_user_id'] !== 'all') {
            $auditBase->where('user_id', (int) $filters['audit_user_id']);
        }
        if (! empty($filters['audit_action']) && $filters['audit_action'] !== 'all') {
            $auditBase->where('action', $filters['audit_action']);
        }
        if (! empty($filters['audit_search'])) {
            $needle = '%'.mb_strtolower(trim((string) $filters['audit_search'])).'%';
            $auditBase->where(function ($q) use ($needle) {
                $q->whereRaw('LOWER(action) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(table_name) LIKE ?', [$needle])
                    ->orWhereRaw("LOWER(COALESCE(reason, '')) LIKE ?", [$needle]);
            });
        }

        $auditLogs = (clone $auditBase)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (AuditLog $log) => $this->formatAuditLogRow($log));

        $auditPreview = AuditLog::query()
            ->with('user:id,name,role')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (AuditLog $log) => $this->formatAuditLogRow($log))
            ->values()
            ->all();

        // Returns detail for tab Retur
        $returnsList = OrderReturn::query()
            ->with(['order:id,no_pesanan,tanggal,store_id,total_jual,total_hpp', 'order.store:id,name', 'confirmer:id,name'])
            ->whereHas('order', function ($q) use ($dateFrom, $dateTo) {
                $q->whereDate('tanggal', '>=', $dateFrom)
                    ->whereDate('tanggal', '<=', $dateTo);
            })
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (OrderReturn $ret) => [
                'id' => $ret->id,
                'order_id' => $ret->order_id,
                'no_pesanan' => $ret->order?->no_pesanan ?? '-',
                'store_name' => $ret->order?->store?->name ?? '-',
                'tanggal' => $ret->order?->tanggal?->toDateString(),
                'reason' => $ret->reason,
                'shipping_bearer' => $ret->shipping_bearer,
                'is_shipping_cost_missing' => (bool) $ret->is_shipping_cost_missing,
                'condition' => $ret->condition,
                'hpp_loss' => (float) $ret->hpp_loss,
                'packing_loss' => (float) $ret->packing_loss,
                'shipping_loss' => (float) $ret->shipping_loss,
                'total_loss' => (float) $ret->hpp_loss + (float) $ret->packing_loss + (float) $ret->shipping_loss,
                'confirmed_by' => $ret->confirmer?->name,
            ])
            ->values()
            ->all();

        // Manual handover list for tab Serah terima manual
        $manualHandovers = \App\Models\HandoverLog::query()
            ->with(['order:id,no_pesanan,no_resi,store_id,status_pesanan', 'order.store:id,name', 'courier:id,official_name', 'user:id,name'])
            ->where('method', 'manual_force')
            ->whereDate('handover_date', '>=', $dateFrom)
            ->whereDate('handover_date', '<=', $dateTo)
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn ($log) => [
                'id' => $log->id,
                'time_wib' => $log->created_at?->setTimezone('Asia/Jakarta')->format('d M H.i'),
                'pickup_session' => str_replace(':', '.', (string) $log->pickup_session),
                'no_pesanan' => $log->order?->no_pesanan ?? '-',
                'store_name' => $log->order?->store?->name ?? '-',
                'courier_name' => $log->courier?->official_name ?? '-',
                'user_name' => $log->user?->name ?? '-',
                'manual_reason' => $log->manual_reason ?? '-',
                'is_cancelled' => $log->cancelled_at !== null,
            ])
            ->values()
            ->all();

        // Warning orders list for tab Order bertanda peringatan
        $warningOrders = Order::query()
            ->with(['store:id,name', 'cs:id,name'])
            ->whereDate('tanggal', '>=', $dateFrom)
            ->whereDate('tanggal', '<=', $dateTo)
            ->where('warning_type', '!=', 'none')
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->orderByRaw("CASE WHEN warning_type = 'negative_profit' THEN 0 ELSE 1 END")
            ->orderByDesc('tanggal')
            ->limit(100)
            ->get()
            ->map(fn (Order $order) => [
                'id' => $order->id,
                'no_pesanan' => $order->no_pesanan,
                'store_name' => $order->store?->name ?? '-',
                'cs_name' => $order->cs?->name ?? '-',
                'tanggal' => $order->tanggal?->toDateString(),
                'total_jual' => (float) $order->total_jual,
                'net_profit' => (float) $order->net_profit,
                'margin_pct' => (float) $order->margin_pct,
                'warning_type' => $order->warning_type,
                'cs_warning_reason' => $order->cs_warning_reason,
                'is_reviewed_by_admin' => (bool) $order->is_reviewed_by_admin,
            ])
            ->values()
            ->all();

        // Month selector options (last 6 months in WIB)
        $monthOptions = [];
        for ($i = 0; $i < 6; $i++) {
            $m = $nowWib->copy()->startOfMonth()->subMonths($i)->locale('id');
            $monthOptions[] = [
                'value' => $m->format('Y-m'),
                'label' => $m->translatedFormat('F Y'),
            ];
        }

        $auditActions = AuditLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->all();

        $auditUsers = User::query()->orderBy('name')->get(['id', 'name']);

        return [
            'tab' => $filters['tab'] ?? 'keuangan',
            'summary' => [
                'net_gmv' => $agg['totals']['net_gmv'],
                'net_profit' => $agg['totals']['net_profit'],
                'profit_completed' => $agg['totals']['profit_completed'],
                'profit_in_transit' => $agg['totals']['profit_in_transit'],
                'return_loss' => $agg['totals']['return_loss'],
                'return_hpp_loss' => $agg['totals']['return_hpp_loss'],
                'return_packing_loss' => $agg['totals']['return_packing_loss'],
                'return_shipping_loss' => $agg['totals']['return_shipping_loss'],
                'is_final' => $agg['is_final'],
            ],
            'byPlatform' => $agg['by_platform'],
            'benchmarkComparison' => [
                'return_benchmark_pct' => (float) $globalFee->return_benchmark_pct,
                'ad_benchmark_pct' => (float) $globalFee->ad_benchmark_pct,
                'stores' => $agg['by_store'],
                'zero_sales_ad_days' => $agg['zero_sales_ad_days'],
            ],
            'auditPreview' => $auditPreview,
            'auditLogs' => $auditLogs,
            'returnsList' => $returnsList,
            'returnByReason' => $agg['return_by_reason'],
            'manualHandovers' => $manualHandovers,
            'warningOrders' => $warningOrders,
            'monthOptions' => $monthOptions,
            'auditActions' => $auditActions,
            'auditUsers' => $auditUsers,
            'filters' => [
                'tab' => $filters['tab'] ?? 'keuangan',
                'month' => $month,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'date_label' => $this->formatDateRangeLabel($dateFrom, $dateTo),
                'audit_user_id' => $filters['audit_user_id'] ?? 'all',
                'audit_action' => $filters['audit_action'] ?? 'all',
                'audit_search' => $filters['audit_search'] ?? '',
            ],
        ];
    }

    /**
     * Ekspor Laporan Keuangan & Audit ke Excel/CSV dan catat ke audit_logs.
     *
     * @param  array<string, mixed>  $filters
     * @return array{content: string, filename: string, content_type: string}
     */
    public function exportAdminFinancialReport(array $filters, string $format, User $admin): array
    {
        $report = $this->getAdminFinancialAuditReport($filters);
        $headers = [
            'Toko',
            'Platform',
            'CS',
            'Operator Iklan',
            'Order',
            'Omzet Bersih (Rp)',
            'HPP Terjual (Rp)',
            'Potongan Platform (Rp)',
            'Biaya Tetap MP (Rp)',
            'Biaya Packing (Rp)',
            'Spend Iklan (Rp)',
            'Kerugian Retur (Rp)',
            'Laba Selesai (Rp)',
            'Laba Sedang Dikirim (Rp)',
            'Laba Bersih (Rp)',
            'Margin (%)',
            'Status Data',
        ];

        $rows = array_map(static fn (array $row): array => [
            $row['store_name'],
            $row['platform'],
            $row['cs_name'],
            $row['operator_name'],
            (int) $row['order_count'],
            (int) round($row['net_gmv']),
            (int) round($row['total_hpp']),
            (int) round($row['platform_fee']),
            (int) round($row['marketplace_fixed_fee']),
            (int) round($row['packing_fee']),
            (int) round($row['ad_spend']),
            (int) round($row['return_loss']),
            (int) round($row['profit_completed']),
            (int) round($row['profit_in_transit']),
            (int) round($row['net_profit']),
            number_format((float) $row['margin_pct'], 1, ',', ''),
            $row['is_final'] ? 'Final' : 'Sementara',
        ], $report['benchmarkComparison']['stores']);

        $this->auditLogService->log(
            action: 'ekspor_laporan_keuangan',
            tableName: 'orders',
            recordId: null,
            oldValues: null,
            newValues: [
                'date_from' => $report['filters']['date_from'],
                'date_to' => $report['filters']['date_to'],
                'format' => $format,
            ],
            reason: 'Ekspor Laporan Keuangan dan Audit Admin',
            userId: $admin->id,
        );

        return $this->buildSpreadsheetDownload(
            'laporan-keuangan-'.$report['filters']['date_from'].'-sd-'.$report['filters']['date_to'],
            $format,
            $headers,
            $rows
        );
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     * @return array{content: string, filename: string, content_type: string}
     */
    public function buildSpreadsheetDownload(string $baseFilename, string $format, array $headers, array $rows): array
    {
        if ($format === 'csv') {
            return [
                'content' => $this->spreadsheetService->generateCsv($headers, $rows, ';'),
                'filename' => "{$baseFilename}.csv",
                'content_type' => 'text/csv; charset=UTF-8',
            ];
        }

        return [
            'content' => $this->spreadsheetService->generateXlsx($headers, $rows),
            'filename' => "{$baseFilename}.xlsx",
            'content_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatAuditLogRow(AuditLog $log): array
    {
        return [
            'id' => $log->id,
            'time_wib' => $log->created_at?->setTimezone('Asia/Jakarta')->format('d M H.i') ?? '-',
            'user_name' => $log->user?->name ?? 'Sistem',
            'action' => $log->action,
            'action_label' => $this->translateAuditAction($log->action),
            'table_name' => $log->table_name,
            'record_id' => $log->record_id,
            'before_summary' => $this->summarizeAuditValues($log->old_values),
            'after_summary' => $this->summarizeAuditValues($log->new_values),
            'reason' => $log->reason,
        ];
    }

    protected function translateAuditAction(string $action): string
    {
        return match ($action) {
            'fee_setting.updated' => 'Ubah parameter biaya',
            'fee_setting.copied' => 'Salin parameter biaya',
            'app_setting.updated' => 'Ubah pengaturan global',
            'product.created' => 'Tambah produk baru',
            'product.updated' => 'Ubah data/HPP produk',
            'product.hpp_applied' => 'Terapkan saran HPP',
            'product.hpp_ignored' => 'Abaikan saran HPP',
            'stock.goods_receipt' => 'Barang masuk gudang',
            'stock.adjustment' => 'Penyesuaian stok',
            'stock.rack_move' => 'Pindah rak produk',
            'stock.opname' => 'Stock opname',
            'order.created' => 'Buat order baru',
            'order.updated' => 'Edit order CS',
            'ubah_status_order' => 'Ubah status order',
            'koreksi_order' => 'Koreksi order admin',
            'tinjau_order_peringatan' => 'Tinjau order peringatan',
            'tandai_retur' => 'Tandai retur pesanan',
            'konfirmasi_retur_gudang' => 'Konfirmasi kondisi retur',
            'warehouse_start_packing' => 'Mulai packing gudang',
            'warehouse_update_tracking' => 'Input/scan resi gudang',
            'warehouse_complete_packing' => 'Selesai packing gudang',
            'warehouse_handover_completed' => 'Serah terima kurir',
            'warehouse_handover_cancelled' => 'Batalkan serah terima',
            'user.password_changed' => 'Ganti password akun',
            'ekspor_laporan_keuangan' => 'Ekspor laporan keuangan',
            'ekspor_laporan_toko' => 'Ekspor laporan toko',
            'ekspor_dashboard_admin' => 'Ekspor ringkasan dashboard',
            default => str_replace(['.', '_'], ' ', $action),
        };
    }

    /**
     * @param  array<string, mixed>|null  $values
     */
    protected function summarizeAuditValues(?array $values): string
    {
        if (empty($values)) {
            return '-';
        }

        $parts = [];
        foreach (array_slice($values, 0, 3, true) as $k => $v) {
            if (is_array($v)) {
                $vStr = json_encode($v, JSON_UNESCAPED_UNICODE);
            } elseif (is_bool($v)) {
                $vStr = $v ? 'Ya' : 'Tidak';
            } else {
                $vStr = (string) ($v ?? '-');
            }
            $parts[] = "{$k}: {$vStr}";
        }

        if (count($values) > 3) {
            $parts[] = '+'.(count($values) - 3).' lainnya';
        }

        return implode(' · ', $parts);
    }
}
