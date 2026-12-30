<?php

namespace App\Http\Controllers;

use App\Http\Requests\CS\BulkUpdateOrderStatusRequest;
use App\Http\Requests\CS\MarkReturnRequest;
use App\Http\Requests\CS\UpdateOrderStatusRequest;
use App\Jobs\ExportSalesJob;
use App\Models\AppSetting;
use App\Models\Courier;
use App\Models\DataTransfer;
use App\Models\Order;
use App\Models\Store;
use App\Services\SalesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SalesController extends Controller
{
    public function __construct(
        private SalesService $salesService
    ) {}

    public function export(Request $request): JsonResponse
    {
        $filters = $request->only(['status', 'store_id', 'date_from', 'date_to', 'search']);

        $transfer = DataTransfer::query()->create([
            'user_id' => $request->user()->id,
            'type' => DataTransfer::TYPE_SALES_EXPORT,
            'status' => DataTransfer::STATUS_PENDING,
            'meta' => ['filters' => $filters],
        ]);

        ExportSalesJob::dispatch($transfer->id, $filters);

        return response()->json([
            'data_transfer_id' => $transfer->id,
            'status' => $transfer->status,
        ], 202);
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $isAdmin = $user->role === 'admin';
        $monitorDaysLimit = (int) (AppSetting::getValue('monitor_days_limit', 7));

        $storeId = $request->input('store_id', 'all');
        $dateFrom = trim((string) $request->input('date_from', '')) ?: now()->subDays(29)->toDateString();
        $dateTo = trim((string) $request->input('date_to', '')) ?: now()->toDateString();
        $courierId = $request->input('courier_id', 'all');
        $search = trim((string) $request->input('search', ''));
        $tab = $request->input('tab', 'all');
        $groupBy = $request->input('group_by', 'none');

        $baseQuery = Order::query()
            ->with(['store:id,name,platform,sync_mode', 'cs:id,name', 'courier:id,official_name', 'items.product:id,name,sku'])
            ->when($storeId !== 'all' && $storeId !== '', fn ($q) => $q->where('store_id', (int) $storeId))
            ->when($dateFrom, fn ($q) => $q->whereDate('tanggal', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('tanggal', '<=', $dateTo))
            ->when($courierId !== 'all' && $courierId !== '', fn ($q) => $q->where('courier_id', (int) $courierId))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . mb_strtolower($search) . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->whereRaw('LOWER(no_pesanan) LIKE ?', [$like])
                        ->orWhereRaw("LOWER(COALESCE(no_resi, '')) LIKE ?", [$like]);
                });
            });

        // Clone untuk menghitung summary & tab counts
        $summaryRow = (clone $baseQuery)
            ->selectRaw("
                COUNT(*) as total_orders,
                COALESCE(SUM(CASE WHEN status_pesanan != 'dibatalkan' THEN total_jual ELSE 0 END), 0) as gmv,
                COALESCE(SUM(CASE WHEN status_pesanan = 'sedang_dikirim' THEN net_profit ELSE 0 END), 0) as profit_in_transit,
                COALESCE(SUM(CASE WHEN status_pesanan = 'pesanan_selesai' THEN net_profit ELSE 0 END), 0) as profit_completed
            ")
            ->first();

        $monitorDateCutoff = now()->subDays($monitorDaysLimit)->toDateString();
        $monitorClosure = function ($q) use ($monitorDateCutoff) {
            $q->where(function ($sub) use ($monitorDateCutoff) {
                $sub->where('status_pesanan', 'sedang_dikirim')
                    ->whereDate('tanggal', '<=', $monitorDateCutoff);
            });
        };

        $tabCounts = [
            'all' => (int) ($summaryRow->total_orders ?? 0),
            'sedang_diproses' => (clone $baseQuery)->where('status_pesanan', 'sedang_diproses')->count(),
            'sedang_dikirim' => (clone $baseQuery)->where('status_pesanan', 'sedang_dikirim')->count(),
            'pesanan_selesai' => (clone $baseQuery)->where('status_pesanan', 'pesanan_selesai')->count(),
            'retur' => (clone $baseQuery)->where('status_pesanan', 'retur')->count(),
            'perlu_dipantau' => (clone $baseQuery)->where($monitorClosure)->count(),
            'rts_followup' => (clone $baseQuery)->where('rts_flag', true)->where('rts_followup_status', 'pending_followup')->count(),
            'arsip_evaluasi' => (clone $baseQuery)->whereIn('marketplace_status', ['UNPAID', 'CANCELLED'])->count(),
        ];

        $listQuery = clone $baseQuery;
        if ($tab === 'perlu_dipantau') {
            $listQuery->where($monitorClosure);
        } elseif ($tab === 'rts_followup') {
            $listQuery->where('rts_flag', true);
        } elseif ($tab === 'arsip_evaluasi') {
            $listQuery->whereIn('marketplace_status', ['UNPAID', 'CANCELLED']);
        } elseif ($tab !== 'all' && in_array($tab, ['sedang_diproses', 'sedang_dikirim', 'pesanan_selesai', 'retur', 'dibatalkan'], true)) {
            $listQuery->where('status_pesanan', $tab);
        }

        $orders = $listQuery
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString()
            ->through(function (Order $order) use ($monitorDateCutoff) {
                $ageDays = $order->tanggal ? (int) $order->tanggal->diffInDays(now()) : 0;
                $isMonitor = $order->status_pesanan === 'sedang_dikirim'
                    && $order->tanggal
                    && $order->tanggal->toDateString() <= $monitorDateCutoff;

                return [
                    'id' => $order->id,
                    'no_pesanan' => $order->no_pesanan,
                    'store_id' => $order->store_id,
                    'store_name' => $order->store?->name ?? '-',
                    'store_sync_mode' => $order->store?->sync_mode ?? 'manual_only',
                    'platform' => $order->store?->platform ?? 'other',
                    'cs_id' => $order->cs_id,
                    'cs_name' => $order->cs?->name ?? '-',
                    'tanggal' => $order->tanggal?->toDateString(),
                    'age_days' => $ageDays,
                    'products_summary' => $order->items->map(fn ($item) => ($item->product?->name ?? 'Produk').' × '.$item->qty)->implode(', '),
                    'courier_name' => $order->courier?->official_name ?? '-',
                    'no_resi' => $order->no_resi,
                    'status_gudang' => $order->status_gudang,
                    'status_pesanan' => $order->status_pesanan,
                    'total_jual' => (float) $order->total_jual,
                    'net_profit' => (float) $order->net_profit,
                    'is_ad_synced' => (bool) $order->is_ad_synced,
                    'is_monitor' => $isMonitor,
                    'warning_type' => $order->warning_type,
                ];
            });

        $stores = Store::query()
            ->when(! $isAdmin, function ($q) use ($user) {
                $q->whereHas('userStores', fn ($us) => $us->where('user_id', $user->id));
            })
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'platform', 'sync_mode']);

        $couriers = Courier::where('is_active', true)
            ->orderBy('official_name')
            ->get(['id', 'official_name']);

        return Inertia::render('CS/Sales', [
            'orders' => $orders,
            'summary' => [
                'total_orders' => (int) ($summaryRow->total_orders ?? 0),
                'gmv' => (float) ($summaryRow->gmv ?? 0),
                'profit_in_transit' => (float) ($summaryRow->profit_in_transit ?? 0),
                'profit_completed' => (float) ($summaryRow->profit_completed ?? 0),
                'monitor_count' => $tabCounts['perlu_dipantau'],
            ],
            'tabCounts' => $tabCounts,
            'stores' => $stores,
            'couriers' => $couriers,
            'isAdmin' => $isAdmin,
            'filters' => [
                'store_id' => $storeId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'courier_id' => $courierId,
                'search' => $search,
                'tab' => $tab,
                'group_by' => $groupBy,
            ],
        ]);
    }

    public function show(Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        $order->load([
            'store:id,name,platform',
            'cs:id,name',
            'courier:id,official_name',
            'items.product:id,name,sku,location_id',
            'items.product.location:id,code',
            'statusLogs.user:id,name',
            'orderReturn',
        ]);

        $adCostAllocated = (float) $order->ad_cost_allocated;
        $isAdSynced = (bool) $order->is_ad_synced;
        $netProfit = (float) $order->net_profit;
        $marginPct = (float) $order->margin_pct;

        if (! $isAdSynced && $order->tanggal && ! in_array($order->status_pesanan, ['dibatalkan', 'retur'], true)) {
            $adCost = \App\Models\AdCost::where('store_id', $order->store_id)
                ->whereDate('ad_date', $order->tanggal->toDateString())
                ->first();

            if ($adCost && (float) $adCost->spend > 0) {
                $totalStoreGmv = (float) \App\Models\Order::where('store_id', $order->store_id)
                    ->whereDate('tanggal', $order->tanggal->toDateString())
                    ->whereNotIn('status_pesanan', ['dibatalkan', 'retur'])
                    ->sum('total_jual');

                if ($totalStoreGmv > 0) {
                    $adCostAllocated = round(((float) $adCost->spend / $totalStoreGmv) * (float) $order->total_jual);
                    $isAdSynced = true;
                    $netProfit = $netProfit - $adCostAllocated;
                    $marginPct = (float) $order->total_jual > 0
                        ? round(($netProfit / (float) $order->total_jual) * 100, 2)
                        : 0.0;
                }
            }
        }

        return response()->json([
            'order' => [
                'id' => $order->id,
                'no_pesanan' => $order->no_pesanan,
                'store_name' => $order->store?->name ?? '-',
                'platform' => $order->store?->platform ?? 'other',
                'tanggal' => $order->tanggal?->toDateString(),
                'cs_name' => $order->cs?->name ?? '-',
                'nama_penerima' => $order->nama_penerima,
                'courier_name' => $order->courier?->official_name ?? '-',
                'no_resi' => $order->no_resi,
                'status_gudang' => $order->status_gudang,
                'status_pesanan' => $order->status_pesanan,
                'total_jual' => (float) $order->total_jual,
                'total_hpp' => (float) $order->total_hpp,
                'platform_fee_pct_snapshot' => (float) $order->platform_fee_pct_snapshot,
                'platform_fee_amount' => (float) $order->platform_fee_amount,
                'marketplace_fixed_fee_snapshot' => (float) $order->marketplace_fixed_fee_snapshot,
                'packing_fee_snapshot' => (float) $order->packing_fee_snapshot,
                'ad_cost_allocated' => $adCostAllocated,
                'is_ad_synced' => $isAdSynced,
                'return_loss_total' => (float) $order->return_loss_total,
                'net_profit' => $netProfit,
                'margin_pct' => $marginPct,
                'warning_type' => $order->warning_type,
                'cs_warning_reason' => $order->cs_warning_reason,
                'is_reviewed_by_admin' => (bool) $order->is_reviewed_by_admin,
                'admin_review_notes' => $order->admin_review_notes,
                'items' => $order->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_name' => $item->product?->name ?? 'Produk',
                    'sku' => $item->product?->sku ?? '-',
                    'rack_code' => $item->product?->location?->code ?? '-',
                    'qty' => (int) $item->qty,
                    'selling_price_per_pcs' => (float) $item->harga_jual_per_pcs,
                    'hpp_snapshot' => (float) $item->hpp_snapshot,
                    'subtotal' => (float) $item->subtotal,
                ]),
                'status_logs' => $order->statusLogs->sortBy('created_at')->values()->map(fn ($log) => [
                    'id' => $log->id,
                    'track' => $log->track,
                    'old_status' => $log->old_status,
                    'new_status' => $log->new_status,
                    'user_name' => $log->user?->name ?? 'Sistem',
                    'reason' => $log->reason,
                    'created_at' => $log->created_at?->timezone('Asia/Jakarta')->format('d M H.i'),
                ]),
                'order_return' => $order->orderReturn ? [
                    'reason' => $order->orderReturn->reason,
                    'shipping_bearer' => $order->orderReturn->shipping_bearer,
                    'return_shipping_cost' => $order->orderReturn->return_shipping_cost !== null ? (float) $order->orderReturn->return_shipping_cost : null,
                    'is_shipping_cost_missing' => (bool) $order->orderReturn->is_shipping_cost_missing,
                    'condition' => $order->orderReturn->condition,
                ] : null,
            ],
        ]);
    }

    public function updateStatus(UpdateOrderStatusRequest $request, Order $order): RedirectResponse
    {
        Gate::authorize('update', $order);

        $this->salesService->updateOrderStatus(
            $order,
            $request->validated('status'),
            $request->validated('reason'),
            $request->user()
        );

        return back()->with('success', "Status order {$order->no_pesanan} berhasil diperbarui.");
    }

    public function bulkUpdateStatus(BulkUpdateOrderStatusRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $orders = Order::whereIn('id', $validated['order_ids'])->get();
        $updatedCount = 0;

        foreach ($orders as $order) {
            Gate::authorize('update', $order);
            $this->salesService->updateOrderStatus(
                $order,
                $validated['status'],
                $validated['reason'] ?? 'Ubah status massal dari halaman Penjualan',
                $user
            );
            $updatedCount++;
        }

        return back()->with('success', "{$updatedCount} order berhasil diperbarui statusnya.");
    }

    public function markReturn(MarkReturnRequest $request, Order $order): RedirectResponse
    {
        Gate::authorize('view', $order);

        $this->salesService->markReturn(
            $order,
            $request->validated(),
            $request->user()
        );

        return back()->with('success', "Order {$order->no_pesanan} berhasil ditandai sebagai Retur.");
    }

    public function updateRtsFollowup(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('view', $order);

        $validated = $request->validate([
            'rts_followup_status' => ['required', 'string', 'in:pending_followup,contacted_courier,resolved'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $order->rts_followup_status = $validated['rts_followup_status'];
        if (! empty($validated['notes'])) {
            $prefix = $order->catatan ? $order->catatan . "\n" : '';
            $order->catatan = $prefix . '[RTS Follow-up] ' . $validated['notes'];
        }
        $order->save();

        return back()->with('success', "Status follow-up RTS {$order->no_pesanan} diperbarui.");
    }

    public function bulkDestroy(Request $request, \App\Services\StockService $stockService): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'order_ids' => ['required', 'array', 'min:1'],
            'order_ids.*' => ['integer', 'exists:orders,id'],
        ]);

        $ids = array_values(array_unique($validated['order_ids']));
        $deletedCount = 0;

        \Illuminate\Support\Facades\DB::transaction(function () use ($ids, $user, $stockService, &$deletedCount) {
            $orders = Order::with('items')->whereIn('id', $ids)->get();

            foreach ($orders as $order) {
                Gate::authorize('update', $order);

                if (! in_array($order->status_pesanan, ['dibatalkan', 'retur'], true)) {
                    $items = $order->items->map(fn ($item) => [
                        'product_id' => $item->product_id,
                        'qty' => $item->qty,
                    ])->all();

                    if ($order->status_gudang === 'diterima_kurir') {
                        $stockService->restoreHandoverStock(
                            $items,
                            Order::class,
                            $order->id,
                            $user->id,
                            "Hapus order {$order->no_pesanan}"
                        );
                    } else {
                        $stockService->releaseStock(
                            $items,
                            Order::class,
                            $order->id,
                            $user->id,
                            "Hapus order {$order->no_pesanan}"
                        );
                    }
                }

                $order->items()->delete();
                $order->statusLogs()->delete();
                $order->delete();
                $deletedCount++;
            }
        });

        app(\App\Services\CacheInvalidationService::class)->bump(
            \App\Services\CacheInvalidationService::DOMAIN_ORDERS,
            \App\Services\CacheInvalidationService::DOMAIN_STOCK
        );

        return back()->with('success', "{$deletedCount} order berhasil dihapus.");
    }
}
