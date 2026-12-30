<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Courier;
use App\Models\HandoverLog;
use App\Models\HppHistory;
use App\Models\MarketplaceWebhookLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\StockOpname;
use App\Models\Store;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function __construct(
        protected ReportService $reportService,
        protected PricingService $pricingService,
        protected AuditLogService $auditLogService,
        protected CacheInvalidationService $cacheInvalidation,
    ) {}

    /**
     * Layar 8 — Dashboard Admin.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getAdminDashboard(array $filters, bool $refresh = false): array
    {
        $range = $this->reportService->resolveDateRange(
            $filters['period'] ?? null,
            $filters['date_from'] ?? null,
            $filters['date_to'] ?? null,
        );

        $dateFrom = $range['date_from'];
        $dateTo = $range['date_to'];
        $csSort = ($filters['cs_sort'] ?? 'profit') === 'gmv' ? 'gmv' : 'profit';
        $adsSort = ($filters['ads_sort'] ?? 'profit') === 'gmv' ? 'gmv' : 'profit';

        $version = $this->cacheInvalidation->versionSuffix([
            CacheInvalidationService::DOMAIN_ORDERS,
            CacheInvalidationService::DOMAIN_STOCK,
            CacheInvalidationService::DOMAIN_ADS,
            CacheInvalidationService::DOMAIN_RECONCILIATION,
        ]);
        $cacheKey = "dashboard:admin:{$dateFrom}:{$dateTo}:{$csSort}:{$adsSort}:{$version}";

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 300, function () use ($range, $dateFrom, $dateTo, $csSort, $adsSort) {
            return $this->computeAdminDashboard($range, $dateFrom, $dateTo, $csSort, $adsSort);
        });
    }

    /**
     * @param  array{period: string, date_from: string, date_to: string, label: string}  $range
     * @return array<string, mixed>
     */
    protected function computeAdminDashboard(array $range, string $dateFrom, string $dateTo, string $csSort, string $adsSort): array
    {

        $agg = $this->reportService->aggregatePeriodFinancials($dateFrom, $dateTo, null);
        $globalFee = $this->pricingService->getActiveFeeSetting(null);
        $adBenchmarkPct = (float) $globalFee->ad_benchmark_pct;
        $marginThreshold = (float) $globalFee->target_margin_pct + (float) $globalFee->return_benchmark_pct;

        // Laba per toko (sorted by net_profit desc)
        $storeProfits = collect($agg['by_store'])
            ->sortByDesc('net_profit')
            ->values()
            ->all();

        // Produk terlaris & Produk margin rendah in period
        $itemStats = OrderItem::query()
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->whereDate('orders.tanggal', '>=', $dateFrom)
            ->whereDate('orders.tanggal', '<=', $dateTo)
            ->whereNotIn('orders.status_pesanan', ['dibatalkan', 'retur'])
            ->groupBy('products.id', 'products.sku', 'products.name')
            ->select([
                'products.id as product_id',
                'products.sku',
                'products.name',
                DB::raw('SUM(order_items.qty) as total_qty'),
                DB::raw('SUM(order_items.subtotal) as total_sales'),
                DB::raw('SUM(order_items.hpp_snapshot * order_items.qty) as total_hpp'),
                DB::raw('SUM(order_items.subtotal * (orders.platform_fee_pct_snapshot / 100.0)) as est_platform_fee'),
            ])
            ->get()
            ->map(function ($row) {
                $sales = (float) $row->total_sales;
                $hpp = (float) $row->total_hpp;
                $platFee = (float) $row->est_platform_fee;
                $estProfit = $sales - $hpp - $platFee;
                $marginPct = $sales > 0 ? round(($estProfit / $sales) * 100, 1) : 0.0;

                return [
                    'product_id' => (int) $row->product_id,
                    'sku' => $row->sku,
                    'name' => $row->name,
                    'total_qty' => (int) $row->total_qty,
                    'total_sales' => round($sales, 2),
                    'margin_pct' => $marginPct,
                ];
            });

        $topProducts = $itemStats
            ->sortByDesc('total_qty')
            ->take(5)
            ->values()
            ->all();

        $lowMarginProductsCount = $itemStats
            ->filter(fn (array $item) => $item['margin_pct'] < $marginThreshold)
            ->count();

        // Perlu perhatian counts
        $negativeProfitOrdersCount = Order::query()
            ->whereDate('tanggal', '>=', $dateFrom)
            ->whereDate('tanggal', '<=', $dateTo)
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->where('warning_type', 'negative_profit')
            ->count();

        $lowStockSkuCount = Product::query()
            ->where('is_active', true)
            ->whereRaw('(stock_physical - stock_reserved) <= stock_min')
            ->count();

        $pendingReturnsCount = OrderReturn::query()
            ->where('condition', 'pending')
            ->count();

        $manualHandoverCount = HandoverLog::query()
            ->where('method', 'manual_force')
            ->whereNull('cancelled_at')
            ->whereDate('handover_date', '>=', $dateFrom)
            ->whereDate('handover_date', '<=', $dateTo)
            ->count();

        $pendingHppCount = HppHistory::query()
            ->where('status', 'pending')
            ->count();

        // Peringkat CS (akumulasi toko)
        $csRanking = $this->buildStaffRanking($agg['by_store'], 'cs', $csSort);

        // Peringkat Operator Iklan
        $adsRanking = $this->buildAdsOperatorRanking($agg['by_store'], $adsSort);

        // Nilai persediaan = stok fisik * HPP aktif (bukan snapshot)
        $inventoryAgg = Product::query()
            ->where('is_active', true)
            ->selectRaw('COUNT(*) as active_sku_count, COALESCE(SUM(stock_physical * hpp), 0) as inventory_value')
            ->first();

        $lastHppApplied = HppHistory::query()
            ->where('status', 'applied')
            ->orderByDesc('applied_at')
            ->orderByDesc('id')
            ->first();

        return [
            'summary' => [
                'net_gmv' => $agg['totals']['net_gmv'],
                'total_hpp' => $agg['totals']['total_hpp'],
                'total_costs' => $agg['totals']['total_costs'],
                'platform_fee' => $agg['totals']['platform_fee'],
                'fixed_fee_total' => round($agg['totals']['marketplace_fixed_fee'] + $agg['totals']['packing_fee'], 2),
                'ad_spend' => $agg['totals']['ad_spend'],
                'return_loss' => $agg['totals']['return_loss'],
                'net_profit' => $agg['totals']['net_profit'],
                'margin_pct' => $agg['totals']['margin_pct'],
                'is_final' => $agg['is_final'],
            ],
            'storeProfits' => $storeProfits,
            'totalActiveStores' => Store::query()->where('is_active', true)->count(),
            'apiStoreNotifications' => $this->getApiStoreNotifications(null),
            'attention' => [
                'negative_profit_orders' => $negativeProfitOrdersCount,
                'low_margin_products' => $lowMarginProductsCount,
                'low_stock_skus' => $lowStockSkuCount,
                'pending_returns' => $pendingReturnsCount,
                'manual_handovers' => $manualHandoverCount,
                'pending_hpp_suggestions' => $pendingHppCount,
            ],
            'csRanking' => $csRanking,
            'adsRanking' => $adsRanking,
            'adBenchmarkPct' => $adBenchmarkPct,
            'topProducts' => $topProducts,
            'inventoryValue' => [
                'total_value' => round((float) ($inventoryAgg->inventory_value ?? 0), 2),
                'active_sku_count' => (int) ($inventoryAgg->active_sku_count ?? 0),
                'last_hpp_applied_at' => $lastHppApplied?->applied_at?->setTimezone('Asia/Jakarta')->format('d M Y H.i'),
            ],
            'filters' => [
                'period' => $range['period'],
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'date_label' => $range['label'],
                'cs_sort' => $csSort,
                'ads_sort' => $adsSort,
            ],
        ];
    }

    /**
     * Ekspor ringkasan Dashboard Admin (CSV/XLSX) dan catat audit log.
     *
     * @param  array<string, mixed>  $filters
     * @return array{content: string, filename: string, content_type: string}
     */
    public function exportAdminSummary(array $filters, string $format, User $admin): array
    {
        $data = $this->getAdminDashboard($filters);

        $headers = [
            'Toko',
            'Platform',
            'CS',
            'Operator Iklan',
            'Order',
            'Omzet Bersih (Rp)',
            'HPP Terjual (Rp)',
            'Potongan Platform (Rp)',
            'Biaya Tetap & Packing (Rp)',
            'Spend Iklan (Rp)',
            'Kerugian Retur (Rp)',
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
            (int) round($row['marketplace_fixed_fee'] + $row['packing_fee']),
            (int) round($row['ad_spend']),
            (int) round($row['return_loss']),
            (int) round($row['net_profit']),
            number_format((float) $row['margin_pct'], 1, ',', ''),
            $row['is_final'] ? 'Final' : 'Sementara',
        ], $data['storeProfits']);

        $this->auditLogService->log(
            action: 'ekspor_dashboard_admin',
            tableName: 'orders',
            recordId: null,
            oldValues: null,
            newValues: [
                'date_from' => $data['filters']['date_from'],
                'date_to' => $data['filters']['date_to'],
                'format' => $format,
            ],
            reason: 'Ekspor ringkasan Dashboard Admin',
            userId: $admin->id,
        );

        return $this->reportService->buildSpreadsheetDownload(
            'dashboard-admin-'.$data['filters']['date_from'].'-sd-'.$data['filters']['date_to'],
            $format,
            $headers,
            $rows
        );
    }

    /**
     * Layar 14 — Dashboard CS.
     *
     * @return array<string, mixed>
     */
    public function getCsDashboard(User $user, bool $refresh = false): array
    {
        $nowWib = Carbon::now('Asia/Jakarta');
        $today = $nowWib->toDateString();
        $version = $this->cacheInvalidation->versionSuffix([
            CacheInvalidationService::DOMAIN_ORDERS,
            CacheInvalidationService::DOMAIN_ADS,
        ]);
        $cacheKey = "dashboard:cs:{$user->id}:{$today}:{$version}";

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 300, fn () => $this->computeCsDashboard($user));
    }

    /**
     * @return array<string, mixed>
     */
    protected function computeCsDashboard(User $user): array
    {
        $nowWib = Carbon::now('Asia/Jakarta');
        $today = $nowWib->toDateString();
        $monthStart = $nowWib->copy()->startOfMonth()->toDateString();
        $monitorDaysLimit = (int) AppSetting::getValue('monitor_days_limit', 7);
        $monitorCutoff = $nowWib->copy()->subDays($monitorDaysLimit)->toDateString();

        $assignedStores = Store::query()
            ->accessibleBy($user)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'platform']);

        $storeIds = $assignedStores->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($storeIds === []) {
            return [
                'assignedStoreCount' => 0,
                'todaySummary' => [
                    'orders_count' => 0,
                    'net_gmv' => 0.0,
                    'uncompleted_profit' => 0.0,
                    'monitor_count' => 0,
                ],
                'monthSummary' => [
                    'date_label' => $this->reportService->formatDateRangeLabel($monthStart, $today),
                    'net_gmv' => 0.0,
                    'net_profit' => 0.0,
                    'margin_pct' => 0.0,
                    'order_count' => 0,
                    'return_ratio_pct' => 0.0,
                    'is_final' => false,
                    'profit_contributions' => [],
                ],
                'perStore' => [],
                'actionItems' => [],
                'apiStoreNotifications' => [],
            ];
        }

        // Today aggregation per store
        $todayOrders = Order::query()
            ->whereIn('store_id', $storeIds)
            ->whereDate('tanggal', $today)
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->get(['id', 'store_id', 'status_pesanan', 'total_jual', 'net_profit']);

        $todayAgg = $this->reportService->aggregatePeriodFinancials($today, $today, $storeIds);
        $todayByStore = collect($todayAgg['by_store'])->keyBy('store_id');

        $monthAgg = $this->reportService->aggregatePeriodFinancials($monthStart, $today, $storeIds);
        $monthByStore = collect($monthAgg['by_store'])->keyBy('store_id');

        $monitorCount = Order::query()
            ->whereIn('store_id', $storeIds)
            ->where('status_pesanan', 'sedang_dikirim')
            ->whereDate('tanggal', '<=', $monitorCutoff)
            ->count();

        $todayUncompletedProfit = $todayOrders
            ->whereIn('status_pesanan', ['sedang_diproses', 'sedang_dikirim'])
            ->sum(fn (Order $o) => (float) $o->net_profit);

        $perStore = [];
        $profitContributions = [];
        $totalMonthProfit = (float) $monthAgg['totals']['net_profit'];

        foreach ($assignedStores as $store) {
            $sToday = $todayOrders->where('store_id', $store->id);
            $todayStoreMetrics = $todayByStore->get($store->id, []);
            $monthStoreMetrics = $monthByStore->get($store->id, []);

            $monthStoreProfit = (float) ($monthStoreMetrics['net_profit'] ?? 0.0);
            $contribPct = $totalMonthProfit != 0.0
                ? (int) round(($monthStoreProfit / $totalMonthProfit) * 100)
                : 0;

            $profitContributions[] = [
                'store_id' => $store->id,
                'store_name' => $store->name,
                'share_pct' => $contribPct,
                'is_negative' => $monthStoreProfit < 0,
            ];

            $perStore[] = [
                'store_id' => $store->id,
                'store_name' => $store->name,
                'platform' => $store->platform,
                'diproses' => $sToday->where('status_pesanan', 'sedang_diproses')->count(),
                'dikirim' => $sToday->where('status_pesanan', 'sedang_dikirim')->count(),
                'selesai' => $sToday->where('status_pesanan', 'pesanan_selesai')->count(),
                'retur' => $sToday->where('status_pesanan', 'retur')->count(),
                'today_net_gmv' => (float) ($todayStoreMetrics['net_gmv'] ?? 0.0),
                'today_profit' => (float) ($todayStoreMetrics['net_profit'] ?? 0.0),
                'month_net_gmv' => (float) ($monthStoreMetrics['net_gmv'] ?? 0.0),
                'month_profit' => $monthStoreProfit,
            ];
        }

        // Perlu tindakan list
        $actionItems = [];

        $cancelledRecent = Order::query()
            ->with('store:id,name')
            ->whereIn('store_id', $storeIds)
            ->where('status_pesanan', 'dibatalkan')
            ->whereDate('tanggal', '>=', $nowWib->copy()->subDays(7)->toDateString())
            ->orderByDesc('updated_at')
            ->limit(4)
            ->get();

        foreach ($cancelledRecent as $order) {
            $actionItems[] = [
                'id' => 'cancel-'.$order->id,
                'order_id' => $order->id,
                'badge' => 'Dibatalkan',
                'tone' => 'danger',
                'no_pesanan' => $order->no_pesanan,
                'store_name' => $order->store?->name ?? '-',
                'hint' => $order->cs_warning_reason ?: 'Ganti produk atau input ulang',
                'url' => '/penjualan?tab=all&search='.urlencode($order->no_pesanan),
            ];
        }

        $negativeOrders = Order::query()
            ->with('store:id,name')
            ->whereIn('store_id', $storeIds)
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->where('warning_type', 'negative_profit')
            ->whereDate('tanggal', '>=', $monthStart)
            ->orderByDesc('tanggal')
            ->limit(4)
            ->get();

        foreach ($negativeOrders as $order) {
            $actionItems[] = [
                'id' => 'neg-'.$order->id,
                'order_id' => $order->id,
                'badge' => 'Laba negatif',
                'tone' => 'danger',
                'no_pesanan' => $order->no_pesanan,
                'store_name' => $order->store?->name ?? '-',
                'hint' => 'Cek harga jual',
                'url' => '/penjualan?search='.urlencode($order->no_pesanan),
            ];
        }

        $missingResi = Order::query()
            ->with('store:id,name')
            ->whereIn('store_id', $storeIds)
            ->where('status_pesanan', 'sedang_diproses')
            ->where(function ($q) {
                $q->whereNull('no_resi')->orWhere('no_resi', '');
            })
            ->orderBy('created_at')
            ->limit(4)
            ->get();

        foreach ($missingResi as $order) {
            $sessionLabel = str_replace(':', '.', $order->pickup_session ?: '16.00');
            $actionItems[] = [
                'id' => 'resi-'.$order->id,
                'order_id' => $order->id,
                'badge' => 'Resi belum terisi',
                'tone' => 'warning',
                'no_pesanan' => $order->no_pesanan,
                'store_name' => $order->store?->name ?? '-',
                'hint' => "Isi resi sebelum sesi {$sessionLabel}",
                'url' => '/order/'.$order->id.'/edit',
            ];
        }

        $monitorOrders = Order::query()
            ->with('store:id,name')
            ->whereIn('store_id', $storeIds)
            ->where('status_pesanan', 'sedang_dikirim')
            ->whereDate('tanggal', '<=', $monitorCutoff)
            ->orderBy('tanggal')
            ->limit(4)
            ->get();

        foreach ($monitorOrders as $order) {
            $age = $order->tanggal ? (int) $order->tanggal->diffInDays($nowWib) : $monitorDaysLimit;
            $actionItems[] = [
                'id' => 'mon-'.$order->id,
                'order_id' => $order->id,
                'badge' => 'Perlu Dipantau',
                'tone' => 'warning',
                'no_pesanan' => $order->no_pesanan,
                'store_name' => $order->store?->name ?? '-',
                'hint' => "Sedang Dikirim {$age} hari, cek marketplace",
                'url' => '/penjualan?tab=perlu_dipantau&search='.urlencode($order->no_pesanan),
            ];
        }

        return [
            'assignedStoreCount' => $assignedStores->count(),
            'todaySummary' => [
                'orders_count' => $todayOrders->count(),
                'net_gmv' => (float) $todayAgg['totals']['net_gmv'],
                'uncompleted_profit' => round($todayUncompletedProfit, 2),
                'monitor_count' => $monitorCount,
            ],
            'monthSummary' => [
                'date_label' => $this->reportService->formatDateRangeLabel($monthStart, $today),
                'net_gmv' => (float) $monthAgg['totals']['net_gmv'],
                'net_profit' => (float) $monthAgg['totals']['net_profit'],
                'margin_pct' => (float) $monthAgg['totals']['margin_pct'],
                'order_count' => (int) $monthAgg['totals']['order_count'],
                'return_ratio_pct' => (float) $monthAgg['totals']['return_ratio_pct'],
                'is_final' => $monthAgg['is_final'],
                'profit_contributions' => $profitContributions,
            ],
            'perStore' => $perStore,
            'actionItems' => $actionItems,
            'apiStoreNotifications' => $this->getApiStoreNotifications($user),
        ];
    }

    /**
     * Layar 15 — Dashboard Gudang (TANPA harga jual maupun laba!).
     *
     * @return array<string, mixed>
     */
    public function getWarehouseDashboard(bool $refresh = false): array
    {
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $version = $this->cacheInvalidation->versionSuffix([
            CacheInvalidationService::DOMAIN_ORDERS,
            CacheInvalidationService::DOMAIN_STOCK,
        ]);
        $cacheKey = "dashboard:warehouse:{$today}:{$version}";

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 300, fn () => $this->computeWarehouseDashboard());
    }

    /**
     * @return array<string, mixed>
     */
    protected function computeWarehouseDashboard(): array
    {
        $nowWib = Carbon::now('Asia/Jakarta');
        $today = $nowWib->toDateString();
        $defaultReadyMinutes = (int) AppSetting::getValue('ready_before_minutes', 60);

        $activeOrders = Order::query()
            ->with('courier:id,official_name,ready_before_minutes')
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->whereIn('status_gudang', ['menunggu_packing', 'proses_packing'])
            ->get(['id', 'courier_id', 'status_gudang', 'pickup_session', 'tanggal']);

        $waitingCount = $activeOrders->where('status_gudang', 'menunggu_packing')->count();
        $packingCount = $activeOrders->where('status_gudang', 'proses_packing')->count();

        $todayHandovers = HandoverLog::query()
            ->with('courier:id,official_name')
            ->whereNull('cancelled_at')
            ->whereDate('handover_date', $today)
            ->get(['id', 'courier_id', 'pickup_session']);

        $handedOverTodayCount = $todayHandovers->count();

        // Build per kurir & sesi table
        $buckets = [];
        $pushBucket = static function (string $courierName, string $session, string $col) use (&$buckets): void {
            $sessionLabel = $session !== '' ? str_replace(':', '.', $session) : '-';
            $key = $courierName.'|'.$sessionLabel;
            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'courier_name' => $courierName,
                    'session' => $sessionLabel,
                    'menunggu' => 0,
                    'packing' => 0,
                    'diterima' => 0,
                ];
            }
            $buckets[$key][$col]++;
        };

        $nearSessionCount = 0;

        foreach ($activeOrders as $order) {
            $courierName = $order->courier?->official_name ?? 'Belum dipilih';
            $session = (string) ($order->pickup_session ?? '');
            $col = $order->status_gudang === 'menunggu_packing' ? 'menunggu' : 'packing';
            $pushBucket($courierName, $session, $col);

            // Check near-session warning
            if ($session !== '' && $order->tanggal) {
                $readyMinutes = (int) ($order->courier?->ready_before_minutes ?? $defaultReadyMinutes);
                [$h, $m] = array_pad(explode(':', str_replace('.', ':', $session)), 2, '0');
                $sessionTime = Carbon::parse($order->tanggal->format('Y-m-d'), 'Asia/Jakarta')
                    ->setTime((int) $h, (int) $m, 0);
                if ($nowWib->greaterThanOrEqualTo($sessionTime->copy()->subMinutes($readyMinutes))) {
                    $nearSessionCount++;
                }
            }
        }

        foreach ($todayHandovers as $log) {
            $courierName = $log->courier?->official_name ?? 'Belum dipilih';
            $session = (string) ($log->pickup_session ?? '');
            $pushBucket($courierName, $session, 'diterima');
        }

        // Include active couriers with configured sessions even if zero? Only show rows with workload, sorted cleanly.
        $courierSessions = collect($buckets)
            ->sortBy([['courier_name', 'asc'], ['session', 'asc']])
            ->values()
            ->all();

        $nextSession = $this->resolveNextPickupSession($nowWib);

        $pendingReturnsCount = OrderReturn::query()
            ->where('condition', 'pending')
            ->count();

        $lowStockSkuCount = Product::query()
            ->where('is_active', true)
            ->whereRaw('(stock_physical - stock_reserved) <= stock_min')
            ->count();

        $draftOpnamesCount = StockOpname::query()
            ->where('status', 'draft')
            ->count();

        return [
            'counts' => [
                'menunggu_packing' => $waitingCount,
                'proses_packing' => $packingCount,
                'diterima_kurir' => $handedOverTodayCount,
            ],
            'nextSession' => $nextSession,
            'courierSessions' => $courierSessions,
            'tasks' => [
                'near_session_count' => $nearSessionCount,
                'ready_before_minutes' => $defaultReadyMinutes,
                'pending_returns_count' => $pendingReturnsCount,
                'low_stock_skus_count' => $lowStockSkuCount,
                'draft_opnames_count' => $draftOpnamesCount,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $storeRows
     * @return array{rows: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    protected function buildStaffRanking(array $storeRows, string $roleKey, string $sortBy): array
    {
        $idField = $roleKey === 'cs' ? 'cs_id' : 'operator_id';
        $nameField = $roleKey === 'cs' ? 'cs_name' : 'operator_name';

        $grouped = [];
        foreach ($storeRows as $row) {
            if (! $row[$idField]) {
                continue;
            }
            $uid = (int) $row[$idField];
            if (! isset($grouped[$uid])) {
                $grouped[$uid] = [
                    'user_id' => $uid,
                    'name' => $row[$nameField],
                    'store_count' => 0,
                    'net_gmv' => 0.0,
                    'net_profit' => 0.0,
                    'margin_pct' => 0.0,
                ];
            }
            $grouped[$uid]['store_count']++;
            $grouped[$uid]['net_gmv'] += (float) $row['net_gmv'];
            $grouped[$uid]['net_profit'] += (float) $row['net_profit'];
        }

        // Also include active CS users with 0 assigned stores so none are missing if needed
        if ($roleKey === 'cs') {
            $activeCs = User::query()->where('role', 'cs')->where('is_active', true)->get(['id', 'name']);
            foreach ($activeCs as $cs) {
                if (! isset($grouped[$cs->id])) {
                    $grouped[$cs->id] = [
                        'user_id' => $cs->id,
                        'name' => $cs->name,
                        'store_count' => 0,
                        'net_gmv' => 0.0,
                        'net_profit' => 0.0,
                        'margin_pct' => 0.0,
                    ];
                }
            }
        }

        foreach ($grouped as &$item) {
            $item['net_gmv'] = round($item['net_gmv'], 2);
            $item['net_profit'] = round($item['net_profit'], 2);
            $item['margin_pct'] = $item['net_gmv'] > 0
                ? round(($item['net_profit'] / $item['net_gmv']) * 100, 1)
                : 0.0;
        }
        unset($item);

        $sortField = $sortBy === 'gmv' ? 'net_gmv' : 'net_profit';
        $rows = collect($grouped)->sortByDesc($sortField)->values()->all();

        $totalStores = array_sum(array_column($rows, 'store_count'));
        $totalGmv = round(array_sum(array_column($rows, 'net_gmv')), 2);
        $totalProfit = round(array_sum(array_column($rows, 'net_profit')), 2);

        return [
            'rows' => $rows,
            'totals' => [
                'store_count' => $totalStores,
                'net_gmv' => $totalGmv,
                'net_profit' => $totalProfit,
                'margin_pct' => $totalGmv > 0 ? round(($totalProfit / $totalGmv) * 100, 1) : 0.0,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $storeRows
     * @return array{rows: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    protected function buildAdsOperatorRanking(array $storeRows, string $sortBy): array
    {
        $grouped = [];
        foreach ($storeRows as $row) {
            if (! $row['operator_id']) {
                continue;
            }
            $uid = (int) $row['operator_id'];
            if (! isset($grouped[$uid])) {
                $grouped[$uid] = [
                    'user_id' => $uid,
                    'name' => $row['operator_name'],
                    'store_count' => 0,
                    'ad_spend' => 0.0,
                    'net_gmv' => 0.0,
                    'net_profit' => 0.0,
                    'roas_real' => null,
                    'diff_vs_benchmark' => 0.0,
                    'scale_count' => 0,
                    'hold_count' => 0,
                    'cut_count' => 0,
                ];
            }
            $grouped[$uid]['store_count']++;
            $grouped[$uid]['ad_spend'] += (float) $row['ad_spend'];
            $grouped[$uid]['net_gmv'] += (float) $row['net_gmv'];
            $grouped[$uid]['net_profit'] += (float) $row['net_profit'];
            $grouped[$uid]['diff_vs_benchmark'] += (float) $row['ad_diff_vs_benchmark'];

            if ($row['ad_decision'] === 'scale') {
                $grouped[$uid]['scale_count']++;
            } elseif ($row['ad_decision'] === 'hold') {
                $grouped[$uid]['hold_count']++;
            } elseif ($row['ad_decision'] === 'cut') {
                $grouped[$uid]['cut_count']++;
            }
        }

        foreach ($grouped as &$item) {
            $item['ad_spend'] = round($item['ad_spend'], 2);
            $item['net_gmv'] = round($item['net_gmv'], 2);
            $item['net_profit'] = round($item['net_profit'], 2);
            $item['diff_vs_benchmark'] = round($item['diff_vs_benchmark'], 2);
            $item['roas_real'] = $item['ad_spend'] > 0
                ? round($item['net_gmv'] / $item['ad_spend'], 1)
                : null;
        }
        unset($item);

        $sortField = $sortBy === 'gmv' ? 'net_gmv' : 'net_profit';
        $rows = collect($grouped)->sortByDesc($sortField)->values()->all();

        $totalSpend = round(array_sum(array_column($rows, 'ad_spend')), 2);
        $totalGmv = round(array_sum(array_column($rows, 'net_gmv')), 2);
        $totalProfit = round(array_sum(array_column($rows, 'net_profit')), 2);
        $totalDiff = round(array_sum(array_column($rows, 'diff_vs_benchmark')), 2);

        return [
            'rows' => $rows,
            'totals' => [
                'store_count' => array_sum(array_column($rows, 'store_count')),
                'ad_spend' => $totalSpend,
                'net_gmv' => $totalGmv,
                'net_profit' => $totalProfit,
                'roas_real' => $totalSpend > 0 ? round($totalGmv / $totalSpend, 1) : null,
                'diff_vs_benchmark' => $totalDiff,
            ],
        ];
    }

    /**
     * @return array{label: string, target_iso: string}
     */
    protected function resolveNextPickupSession(Carbon $nowWib): array
    {
        $hour = $nowWib->hour;
        if ($hour < 12) {
            $target = $nowWib->copy()->setTime(12, 0, 0);
            $label = '12.00';
        } elseif ($hour < 16) {
            $target = $nowWib->copy()->setTime(16, 0, 0);
            $label = '16.00';
        } else {
            $target = $nowWib->copy()->addDay()->setTime(12, 0, 0);
            $label = '12.00 (besok)';
        }

        return [
            'label' => $label,
            'target_iso' => $target->toIso8601String(),
        ];
    }

    /**
     * Ringkasan notifikasi per toko untuk sync_mode api_active & hybrid_fallback (anti N+1).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function getApiStoreNotifications(?User $user = null): array
    {
        $storeQuery = Store::query()
            ->where('is_active', true)
            ->whereIn('sync_mode', ['api_active', 'hybrid_fallback'])
            ->orderBy('name');

        if ($user !== null) {
            $storeQuery->accessibleBy($user);
        }

        $stores = $storeQuery->get([
            'id',
            'name',
            'platform',
            'sync_mode',
            'auth_expire_at',
            'refresh_token_expires_at',
            'access_token_expires_at',
        ]);

        if ($stores->isEmpty()) {
            return [];
        }

        $storeIds = $stores->pluck('id')->map(fn ($id) => (int) $id)->all();

        $orderStats = Order::query()
            ->whereIn('store_id', $storeIds)
            ->where('status_pesanan', 'diproses')
            ->whereNotIn('status_gudang', ['unpaid_archive', 'cancelled_archive'])
            ->groupBy('store_id')
            ->select([
                'store_id',
                DB::raw('COUNT(*) as pending_process_count'),
                DB::raw("SUM(CASE WHEN no_resi IS NULL OR no_resi = '' THEN 1 ELSE 0 END) as missing_resi_count"),
            ])
            ->get()
            ->keyBy('store_id');

        $webhookStats = MarketplaceWebhookLog::query()
            ->whereIn('store_id', $storeIds)
            ->where('status', 'failed')
            ->groupBy('store_id')
            ->select([
                'store_id',
                DB::raw('COUNT(*) as failed_webhook_count'),
                DB::raw('MAX(id) as latest_failed_id'),
            ])
            ->get()
            ->keyBy('store_id');

        $nowWib = Carbon::now('Asia/Jakarta');

        return $stores->map(function (Store $store) use ($orderStats, $webhookStats, $nowWib) {
            $orderRow = $orderStats->get($store->id);
            $webhookRow = $webhookStats->get($store->id);

            $pendingProcessCount = (int) ($orderRow->pending_process_count ?? 0);
            $missingResiCount = (int) ($orderRow->missing_resi_count ?? 0);
            $failedWebhookCount = (int) ($webhookRow->failed_webhook_count ?? 0);
            $latestFailedId = $webhookRow->latest_failed_id ?? null;
            $latestWebhookCode = $latestFailedId !== null
                ? 'WH-'.strtoupper((string) $store->platform).'-'.$latestFailedId
                : null;

            $expireAt = $store->auth_expire_at
                ?? $store->refresh_token_expires_at
                ?? $store->access_token_expires_at;

            $tokenStatus = 'unknown';
            $tokenDaysRemaining = null;
            $isH14Warning = false;

            if ($expireAt !== null) {
                $expireWib = $expireAt->copy()->setTimezone('Asia/Jakarta');
                $tokenDaysRemaining = (int) $nowWib->copy()->startOfDay()->diffInDays($expireWib->copy()->startOfDay(), false);

                if ($expireWib->lte($nowWib)) {
                    $tokenStatus = 'expired';
                    $isH14Warning = true;
                } elseif ($tokenDaysRemaining <= 14) {
                    $tokenStatus = 'warning_h14';
                    $isH14Warning = true;
                } else {
                    $tokenStatus = 'ok';
                }
            }

            $needsAction = $pendingProcessCount > 0
                || $missingResiCount > 0
                || $failedWebhookCount > 0
                || $isH14Warning;

            return [
                'store_id' => (int) $store->id,
                'store_name' => (string) $store->name,
                'platform' => (string) $store->platform,
                'sync_mode' => (string) $store->sync_mode,
                'pending_process_count' => $pendingProcessCount,
                'missing_resi_count' => $missingResiCount,
                'token_status' => $tokenStatus,
                'token_days_remaining' => $tokenDaysRemaining,
                'is_h14_warning' => $isH14Warning,
                'failed_webhook_count' => $failedWebhookCount,
                'latest_webhook_code' => $latestWebhookCode,
                'needs_action' => $needsAction,
            ];
        })->sortBy([
            ['needs_action', 'desc'],
            ['pending_process_count', 'desc'],
            ['store_name', 'asc'],
        ])->values()->all();
    }
}
