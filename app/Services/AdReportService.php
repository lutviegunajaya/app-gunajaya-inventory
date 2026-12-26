<?php

namespace App\Services;

use App\Models\AdCost;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AdReportService
{
    public function __construct(
        protected AdSyncService $adSyncService,
        protected SettingsService $settingsService,
    ) {}

    /**
     * Get accessible stores for a user (admin sees all active stores; operator_iklan sees assigned stores).
     */
    public function getAccessibleStores(User $user): Collection
    {
        $query = Store::where('is_active', true)->with(['operatorIklan']);

        if ($user->role !== 'admin') {
            $storeIds = \Illuminate\Support\Facades\DB::table('user_stores')
                ->where('user_id', $user->id)
                ->where('role_context', 'operator_iklan')
                ->pluck('store_id');
            $query->whereIn('id', $storeIds);
        }

        return $query->orderBy('name')->get();
    }

    /**
     * Layar 9: Daily Ads list & summary for Admin & Operator Iklan.
     */
    public function getDailyAdsData(User $user, string $adDate, ?int $operatorId = null): array
    {
        $stores = $this->getAccessibleStores($user);
        if ($operatorId && $user->role === 'admin') {
            $stores = $stores->filter(fn (Store $s) => $s->operatorIklan->contains('id', $operatorId));
        }

        $storeIds = $stores->pluck('id');
        $adCosts = AdCost::whereIn('store_id', $storeIds)
            ->whereDate('ad_date', $adDate)
            ->get()
            ->keyBy('store_id');

        $orders = Order::whereIn('store_id', $storeIds)
            ->whereDate('tanggal', $adDate)
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->get()
            ->groupBy('store_id');

        $fee = $this->settingsService->getGlobalFeeSetting();
        $adBenchmarkPct = (float) ($fee->ad_benchmark_pct ?? 11.0);
        $primaRoas = $adBenchmarkPct > 0 ? round(100 / $adBenchmarkPct, 2) : 9.09;
        $bepRoas = 4.17;
        $provisionalDays = 20;
        $isFinal = Carbon::parse($adDate)->diffInDays(now('Asia/Jakarta')) > $provisionalDays;

        $rows = [];
        $totalSpend = 0.0;
        $totalNetGmv = 0.0;
        $totalBudgetCap = 0.0;

        foreach ($stores as $store) {
            $adCost = $adCosts->get($store->id);
            $storeOrders = $orders->get($store->id, collect());
            $activeOrders = $storeOrders->where('status_pesanan', '!=', 'retur');
            $returnOrders = $storeOrders->where('status_pesanan', 'retur');

            $spend = $adCost ? (float) $adCost->spend : 0.0;
            $clicks = $adCost ? (int) $adCost->clicks : 0;
            $cpc = $clicks > 0 ? round($spend / $clicks) : 0;
            $netGmv = (float) $activeOrders->sum('total_jual');
            $returnLoss = (float) $returnOrders->sum('return_loss_total');
            $netProfit = $netGmv > 0
                ? (float) $activeOrders->sum('net_profit') - $returnLoss
                : -$spend - $returnLoss;

            $roasReal = $spend > 0 ? round($netGmv / $spend, 2) : 0.0;
            $operator = $store->operatorIklan->first();

            $totalSpend += $spend;
            $totalNetGmv += $netGmv;
            $totalBudgetCap += $adCost && $adCost->daily_budget_cap ? (float) $adCost->daily_budget_cap : 0.0;

            $rows[] = [
                'ad_cost_id' => $adCost?->id,
                'store_id' => $store->id,
                'store_name' => $store->name,
                'platform' => $store->platform,
                'operator_name' => $operator?->name ?? '-',
                'spend' => $spend,
                'clicks' => $clicks,
                'ad_orders' => $adCost ? (int) $adCost->ad_orders : 0,
                'cpc' => $cpc,
                'net_gmv' => $netGmv,
                'roas_real' => $roasReal,
                'net_profit' => round($netProfit),
                'is_final' => $isFinal,
                'recommendation' => $this->adSyncService->getRecommendation($roasReal, $primaRoas, $bepRoas),
                'is_cut_loss' => $roasReal > 0 && $roasReal < $bepRoas,
            ];
        }

        $totalRoas = $totalSpend > 0 ? round($totalNetGmv / $totalSpend, 2) : 0.0;

        return [
            'rows' => $rows,
            'summary' => [
                'total_spend' => $totalSpend,
                'total_budget_cap' => $totalBudgetCap,
                'total_roas' => $totalRoas,
                'prima_roas' => $primaRoas,
                'bep_roas' => $bepRoas,
            ],
            'alerts' => $this->buildAlerts($rows, $storeIds, $adDate),
        ];
    }

    /**
     * Layar 34: Operator Iklan Dashboard (accumulated across assigned stores).
     */
    public function getOperatorDashboard(User $user, string $period = 'month', string $sortBy = 'profit'): array
    {
        $stores = $this->getAccessibleStores($user);
        $storeIds = $stores->pluck('id');

        $now = now('Asia/Jakarta');
        [$startDate, $endDate] = match ($period) {
            'today' => [$now->copy()->toDateString(), $now->copy()->toDateString()],
            'week' => [$now->copy()->startOfWeek()->toDateString(), $now->copy()->toDateString()],
            default => [$now->copy()->startOfMonth()->toDateString(), $now->copy()->toDateString()],
        };

        $adCosts = AdCost::whereIn('store_id', $storeIds)
            ->whereDate('ad_date', '>=', $startDate)
            ->whereDate('ad_date', '<=', $endDate)
            ->get()
            ->groupBy('store_id');

        $orders = Order::whereIn('store_id', $storeIds)
            ->whereDate('tanggal', '>=', $startDate)
            ->whereDate('tanggal', '<=', $endDate)
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->get()
            ->groupBy('store_id');

        $fee = $this->settingsService->getGlobalFeeSetting();
        $adBenchmarkPct = (float) ($fee->ad_benchmark_pct ?? 11.0);
        $primaRoas = $adBenchmarkPct > 0 ? round(100 / $adBenchmarkPct, 2) : 9.09;
        $bepRoas = 4.17;

        $storeRows = [];
        $scaleUpCount = 0;
        $holdCount = 0;
        $cutLossCount = 0;

        foreach ($stores as $store) {
            $sAds = $adCosts->get($store->id, collect());
            $sOrders = $orders->get($store->id, collect());
            $active = $sOrders->where('status_pesanan', '!=', 'retur');
            $returns = $sOrders->where('status_pesanan', 'retur');

            $spend = (float) $sAds->sum('spend');
            $netGmv = (float) $active->sum('total_jual');
            $returnLoss = (float) $returns->sum('return_loss_total');
            $netProfit = $netGmv > 0
                ? (float) $active->sum('net_profit') - $returnLoss
                : -$spend - $returnLoss;

            $roasReal = $spend > 0 ? round($netGmv / $spend, 2) : 0.0;
            $rec = $this->adSyncService->getRecommendation($roasReal, $primaRoas, $bepRoas);

            if (str_starts_with($rec, 'Scale Up')) {
                $scaleUpCount++;
            } elseif ($rec === 'Cut Loss') {
                $cutLossCount++;
            } else {
                $holdCount++;
            }

            $storeRows[] = [
                'store_id' => $store->id,
                'store_name' => $store->name,
                'platform' => $store->platform,
                'spend' => $spend,
                'net_gmv' => $netGmv,
                'roas_real' => $roasReal,
                'net_profit' => round($netProfit),
                'recommendation' => $rec,
            ];
        }

        usort($storeRows, function ($a, $b) use ($sortBy) {
            return match ($sortBy) {
                'roas' => $b['roas_real'] <=> $a['roas_real'],
                'spend' => $b['spend'] <=> $a['spend'],
                default => $b['net_profit'] <=> $a['net_profit'],
            };
        });

        $totalSpend = array_sum(array_column($storeRows, 'spend'));
        $totalNetGmv = array_sum(array_column($storeRows, 'net_gmv'));
        $totalNetProfit = array_sum(array_column($storeRows, 'net_profit'));
        $totalRoas = $totalSpend > 0 ? round($totalNetGmv / $totalSpend, 2) : 0.0;

        return [
            'period' => $period,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'store_count' => $stores->count(),
            'summary' => [
                'total_spend' => $totalSpend,
                'total_net_gmv' => $totalNetGmv,
                'total_net_profit' => $totalNetProfit,
                'total_roas' => $totalRoas,
                'prima_roas' => $primaRoas,
                'bep_roas' => $bepRoas,
            ],
            'recommendations' => [
                'scale_up' => $scaleUpCount,
                'hold' => $holdCount,
                'cut_loss' => $cutLossCount,
            ],
            'stores' => $storeRows,
        ];
    }

    /**
     * Layar 44: Rekap Toko (read-only summary per store).
     */
    public function getStoreRecap(
        User $user,
        string $granularity = 'month',
        ?string $refDate = null,
        ?int $storeId = null,
        ?string $platform = null,
    ): array {
        $stores = $this->getAccessibleStores($user);
        if ($storeId) {
            $stores = $stores->where('id', $storeId);
        }
        if ($platform && $platform !== 'all') {
            $stores = $stores->where('platform', $platform);
        }

        $date = $refDate ? Carbon::parse($refDate, 'Asia/Jakarta') : now('Asia/Jakarta');
        [$startDate, $endDate] = match ($granularity) {
            'day' => [$date->copy()->toDateString(), $date->copy()->toDateString()],
            'week' => [$date->copy()->startOfWeek()->toDateString(), $date->copy()->endOfWeek()->toDateString()],
            'year' => [$date->copy()->startOfYear()->toDateString(), $date->copy()->endOfYear()->toDateString()],
            default => [$date->copy()->startOfMonth()->toDateString(), $date->copy()->endOfMonth()->toDateString()],
        };

        $storeIds = $stores->pluck('id');
        $adCosts = AdCost::whereIn('store_id', $storeIds)
            ->whereDate('ad_date', '>=', $startDate)
            ->whereDate('ad_date', '<=', $endDate)
            ->get()
            ->groupBy('store_id');

        $orders = Order::whereIn('store_id', $storeIds)
            ->whereDate('tanggal', '>=', $startDate)
            ->whereDate('tanggal', '<=', $endDate)
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->get()
            ->groupBy('store_id');

        $rows = [];
        foreach ($stores as $store) {
            $sOrders = $orders->get($store->id, collect());
            $active = $sOrders->where('status_pesanan', '!=', 'retur');
            $returns = $sOrders->where('status_pesanan', 'retur');
            $sAds = $adCosts->get($store->id, collect());

            $grossGmv = (float) $sOrders->sum('total_jual');
            $returnGmv = (float) $returns->sum('total_jual');
            $netGmv = (float) $active->sum('total_jual');
            $totalHpp = (float) $active->sum('total_hpp');
            $platformFee = (float) $active->sum('platform_fee_amount');
            $fixedFee = (float) $active->sum('marketplace_fixed_fee_snapshot');
            $packingFee = (float) $sOrders->sum('packing_fee_snapshot');
            $adSpend = (float) $sAds->sum('spend');
            $returnLoss = (float) $returns->sum('return_loss_total');

            $netProfit = $netGmv - $totalHpp - $platformFee - $fixedFee - $packingFee - $adSpend - $returnLoss;
            $marginPct = $netGmv > 0 ? round(($netProfit / $netGmv) * 100, 1) : 0.0;
            $roasReal = $adSpend > 0 ? round($netGmv / $adSpend, 2) : 0.0;

            $rows[] = [
                'store_id' => $store->id,
                'store_name' => $store->name,
                'platform' => $store->platform,
                'order_count' => $sOrders->count(),
                'gross_gmv' => $grossGmv,
                'return_count' => $returns->count(),
                'return_gmv' => $returnGmv,
                'net_gmv' => $netGmv,
                'total_hpp' => $totalHpp,
                'platform_fee' => $platformFee,
                'fixed_fee' => $fixedFee,
                'packing_fee' => $packingFee,
                'ad_spend' => $adSpend,
                'return_loss' => $returnLoss,
                'net_profit' => round($netProfit),
                'margin_pct' => $marginPct,
                'roas_real' => $roasReal,
            ];
        }

        return [
            'granularity' => $granularity,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'rows' => $rows,
        ];
    }

    /**
     * Layar 26: Laporan Mingguan Iklan (7 days).
     */
    public function getWeeklyReport(?string $startDate = null): array
    {
        $start = $startDate
            ? Carbon::parse($startDate, 'Asia/Jakarta')->startOfDay()
            : now('Asia/Jakarta')->subDays(6)->startOfDay();
        $end = $start->copy()->addDays(6);

        $stores = Store::where('is_active', true)->orderBy('name')->get();
        $adCosts = AdCost::whereDate('ad_date', '>=', $start->toDateString())
            ->whereDate('ad_date', '<=', $end->toDateString())
            ->get();
        $orders = Order::whereDate('tanggal', '>=', $start->toDateString())
            ->whereDate('tanggal', '<=', $end->toDateString())
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->get();

        $fee = $this->settingsService->getGlobalFeeSetting();
        $adBenchmarkPct = (float) ($fee->ad_benchmark_pct ?? 11.0);
        $returnBenchmarkPct = (float) ($fee->return_benchmark_pct ?? 9.0);
        $primaRoas = $adBenchmarkPct > 0 ? round(100 / $adBenchmarkPct, 2) : 9.09;
        $bepRoas = 4.17;
        $provisionalDays = 20;

        $dailyChart = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $dStr = $d->toDateString();
            $dayActive = $orders->filter(fn ($o) => $o->tanggal->toDateString() === $dStr && $o->status_pesanan !== 'retur');
            $daySpend = (float) $adCosts->filter(fn ($a) => $a->ad_date->toDateString() === $dStr)->sum('spend');
            $dayNetGmv = (float) $dayActive->sum('total_jual');
            $dailyChart[] = [
                'date' => $dStr,
                'label' => $d->translatedFormat('D j'),
                'net_gmv' => $dayNetGmv,
                'spend' => $daySpend,
                'roas_real' => $daySpend > 0 ? round($dayNetGmv / $daySpend, 2) : 0.0,
                'is_final' => $d->diffInDays(now('Asia/Jakarta')) > $provisionalDays,
            ];
        }

        $storeRows = [];
        foreach ($stores as $store) {
            $sOrders = $orders->where('store_id', $store->id);
            $active = $sOrders->where('status_pesanan', '!=', 'retur');
            $returns = $sOrders->where('status_pesanan', 'retur');
            $spend = (float) $adCosts->where('store_id', $store->id)->sum('spend');

            $gmv = (float) $sOrders->sum('total_jual');
            $returnGmv = (float) $returns->sum('total_jual');
            $netGmv = (float) $active->sum('total_jual');
            $returnLoss = (float) $returns->sum('return_loss_total');
            $netProfit = $netGmv > 0 ? (float) $active->sum('net_profit') - $returnLoss : -$spend - $returnLoss;
            $roasReal = $spend > 0 ? round($netGmv / $spend, 2) : 0.0;

            $storeRows[] = [
                'store_id' => $store->id,
                'store_name' => $store->name,
                'platform' => $store->platform,
                'spend' => $spend,
                'gmv' => $gmv,
                'return_gmv' => $returnGmv,
                'net_gmv' => $netGmv,
                'roas_real' => $roasReal,
                'net_profit' => round($netProfit),
                'recommendation' => $this->adSyncService->getRecommendation($roasReal, $primaRoas, $bepRoas),
            ];
        }

        $totalSpend = array_sum(array_column($storeRows, 'spend'));
        $totalGmv = array_sum(array_column($storeRows, 'gmv'));
        $totalNetGmv = array_sum(array_column($storeRows, 'net_gmv'));
        $totalNetProfit = array_sum(array_column($storeRows, 'net_profit'));
        $totalRoas = $totalSpend > 0 ? round($totalNetGmv / $totalSpend, 2) : 0.0;
        $adBenchmarkAmount = round($totalGmv * ($adBenchmarkPct / 100));
        $totalReturnLoss = (float) $orders->where('status_pesanan', 'retur')->sum('return_loss_total');
        $returnBenchmarkAmount = round($totalGmv * ($returnBenchmarkPct / 100));

        return [
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'summary' => [
                'total_spend' => $totalSpend,
                'total_gmv' => $totalGmv,
                'total_net_gmv' => $totalNetGmv,
                'total_net_profit' => $totalNetProfit,
                'total_roas' => $totalRoas,
                'prima_roas' => $primaRoas,
                'bep_roas' => $bepRoas,
                'ad_benchmark_pct' => $adBenchmarkPct,
                'ad_benchmark_amount' => $adBenchmarkAmount,
                'ad_variance' => $adBenchmarkAmount - $totalSpend,
                'return_benchmark_pct' => $returnBenchmarkPct,
                'return_benchmark_amount' => $returnBenchmarkAmount,
                'total_return_loss' => $totalReturnLoss,
                'return_variance' => $returnBenchmarkAmount - $totalReturnLoss,
            ],
            'daily_chart' => $dailyChart,
            'stores' => $storeRows,
        ];
    }

    protected function buildAlerts(array $rows, Collection $storeIds, string $adDate): array
    {
        $alerts = [];
        foreach ($rows as $row) {
            if ($row['is_cut_loss']) {
                $alerts[] = "{$row['store_name']} di bawah BEP (ROAS {$row['roas_real']}x)";
            }
        }
        $lowStockCount = Product::where('is_active', true)
            ->whereColumn('stock_physical', '<=', 'stock_min')
            ->count();
        if ($lowStockCount > 0) {
            $alerts[] = "{$lowStockCount} SKU stok menipis";
        }

        return $alerts;
    }
}
