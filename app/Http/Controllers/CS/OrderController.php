<?php

namespace App\Http\Controllers\CS;

use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CS\StoreOrderRequest;
use App\Http\Requests\CS\UpdateOrderRequest;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Services\OrderService;
use App\Services\PricingService;
use App\Services\ProfitCalculatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function __construct(
        protected OrderService $orderService,
        protected PricingService $pricingService,
        protected ProfitCalculatorService $profitCalculator,
    ) {}

    public function create(Request $request): Response
    {
        Gate::authorize('create', Order::class);

        $user = $request->user();
        $storeIds = $user->accessibleStoreIds();

        $stores = Store::query()
            ->whereIn('id', $storeIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'platform', 'sync_mode'])
            ->map(function (Store $store): array {
                $fee = $this->pricingService->getActiveFeeSetting($store->id);
                $thresholds = $this->pricingService->getMarginThresholds($fee);

                return [
                    'id' => $store->id,
                    'name' => $store->name,
                    'platform' => $store->platform,
                    'sync_mode' => $store->sync_mode,
                    'fee_setting' => [
                        'platform_fee_pct' => (float) $fee->platform_fee_pct,
                        'marketplace_fixed_fee' => (float) $fee->marketplace_fixed_fee,
                        'packing_fee' => (float) $fee->packing_fee,
                        'ad_benchmark_pct' => (float) $fee->ad_benchmark_pct,
                        'return_benchmark_pct' => (float) $fee->return_benchmark_pct,
                        'target_margin_pct' => (float) $fee->target_margin_pct,
                    ],
                    'thresholds' => $thresholds,
                ];
            })
            ->values();

        $couriers = Courier::query()
            ->where('is_active', true)
            ->orderBy('official_name')
            ->get(['id', 'official_name', 'pickup_sessions']);

        return Inertia::render('CS/CreateOrder', [
            'stores' => $stores,
            'couriers' => $couriers,
            'is_admin' => $user->isAdmin(),
        ]);
    }

    public function lookupProducts(Request $request): JsonResponse
    {
        Gate::authorize('create', Order::class);

        $q = trim((string) $request->query('q', ''));
        $storeId = $request->integer('store_id') ?: null;

        if ($q === '') {
            return response()->json(['products' => []]);
        }

        $products = Product::query()
            ->with('location:id,code')
            ->where('is_active', true)
            ->where(function ($query) use ($q): void {
                $query->where('barcode', $q)
                    ->orWhere('sku', 'like', "%{$q}%")
                    ->orWhere('name', 'like', "%{$q}%")
                    ->orWhere('barcode', 'like', "%{$q}%");
            })
            ->orderByRaw('CASE WHEN barcode = ? THEN 0 WHEN sku = ? THEN 1 ELSE 2 END', [$q, $q])
            ->orderBy('name')
            ->limit(25)
            ->get();

        $mapped = $products->map(function (Product $product) use ($storeId): array {
            $pricing = $this->pricingService->calculateSuggestedPrices((float) $product->hpp, $storeId);

            return [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'barcode' => $product->barcode,
                'photo_path' => $product->photo_path,
                'location_code' => $product->location?->code ?? '-',
                'hpp' => (float) $product->hpp,
                'stock_physical' => $product->stock_physical,
                'stock_reserved' => $product->stock_reserved,
                'stock_available' => $product->stock_available,
                'suggested_price' => $pricing['suggested_price'],
                'is_wholesale' => $pricing['is_wholesale'],
                'default_min_qty' => $pricing['default_min_qty'],
                'tiers' => $pricing['tiers'],
            ];
        })->values();

        return response()->json([
            'products' => $mapped,
            'exact_match' => $mapped->first(fn (array $p) => $p['barcode'] === $q || mb_strtolower($p['sku']) === mb_strtolower($q)),
        ]);
    }

    public function checkOrderNo(Request $request): JsonResponse
    {
        Gate::authorize('create', Order::class);

        $storeId = $request->integer('store_id');
        $noPesanan = trim((string) $request->query('no_pesanan', ''));

        if ($storeId <= 0 || $noPesanan === '') {
            return response()->json(['exists' => false, 'order' => null]);
        }

        if (! $request->user()->canAccessStore($storeId)) {
            abort(403);
        }

        $existing = Order::withoutGlobalScope('store')
            ->where('store_id', $storeId)
            ->where('no_pesanan', $noPesanan)
            ->first(['id', 'no_pesanan', 'tanggal', 'status_gudang', 'status_pesanan']);

        return response()->json([
            'exists' => $existing !== null,
            'order' => $existing,
        ]);
    }

    public function store(StoreOrderRequest $request): RedirectResponse
    {
        try {
            $order = $this->orderService->createOrder(
                $request->validated(),
                (int) $request->user()->id,
                $request->boolean('admin_override'),
                $request->input('override_reason'),
            );

            return redirect()
                ->route('orders.create')
                ->with('success', "Order {$order->no_pesanan} berhasil disimpan (Status: Menunggu Packing).");
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages([
                'items' => $e->getMessage(),
            ]);
        }
    }

    public function edit(Order $order): Response
    {
        Gate::authorize('update', $order);

        $order->load([
            'store:id,name,platform',
            'courier:id,official_name',
            'items.product.location:id,code',
            'statusLogs.user:id,name',
        ]);

        $couriers = Courier::query()
            ->where('is_active', true)
            ->orderBy('official_name')
            ->get(['id', 'official_name', 'pickup_sessions']);

        $items = $order->items->map(function ($item): array {
            $product = $item->product;
            $pricing = $this->pricingService->calculateSuggestedPrices((float) $item->hpp_snapshot, $order->store_id ?? null);

            return [
                'product_id' => $item->product_id,
                'sku' => $product?->sku ?? '-',
                'name' => $product?->name ?? 'Produk',
                'location_code' => $product?->location?->code ?? '-',
                'stock_available' => ($product?->stock_available ?? 0) + $item->qty,
                'qty' => $item->qty,
                'original_qty' => $item->qty,
                'harga_jual_per_pcs' => (float) $item->harga_jual_per_pcs,
                'hpp_snapshot' => (float) $item->hpp_snapshot,
                'is_existing' => true,
                'suggested_price' => $pricing['suggested_price'],
            ];
        })->values();

        $thresholdPct = $order->is_ad_synced
            ? round((float) $order->target_margin_pct_snapshot + (float) $order->return_benchmark_pct_snapshot, 2)
            : round((float) $order->target_margin_pct_snapshot + (float) $order->ad_benchmark_pct_snapshot + (float) $order->return_benchmark_pct_snapshot, 2);

        return Inertia::render('CS/EditOrder', [
            'order' => [
                'id' => $order->id,
                'store_id' => $order->store_id,
                'store_name' => $order->store?->name ?? '-',
                'store_platform' => $order->store?->platform ?? '-',
                'no_pesanan' => $order->no_pesanan,
                'tanggal' => $order->tanggal?->format('Y-m-d'),
                'nama_penerima' => $order->nama_penerima,
                'courier_id' => $order->courier_id,
                'no_resi' => $order->no_resi ?? '',
                'catatan' => $order->catatan ?? '',
                'status_gudang' => $order->status_gudang,
                'status_pesanan' => $order->status_pesanan,
                'total_jual' => (float) $order->total_jual,
                'total_hpp' => (float) $order->total_hpp,
                'platform_fee_pct_snapshot' => (float) $order->platform_fee_pct_snapshot,
                'platform_fee_amount' => (float) $order->platform_fee_amount,
                'marketplace_fixed_fee_snapshot' => (float) $order->marketplace_fixed_fee_snapshot,
                'packing_fee_snapshot' => (float) $order->packing_fee_snapshot,
                'ad_cost_allocated' => (float) $order->ad_cost_allocated,
                'is_ad_synced' => (bool) $order->is_ad_synced,
                'net_profit' => (float) $order->net_profit,
                'margin_pct' => (float) $order->margin_pct,
                'warning_type' => $order->warning_type,
                'cs_warning_reason' => $order->cs_warning_reason ?? '',
                'threshold_pct' => $thresholdPct,
                'items' => $items,
                'status_logs' => $order->statusLogs->map(fn ($log) => [
                    'id' => $log->id,
                    'track' => $log->track,
                    'old_status' => $log->old_status,
                    'new_status' => $log->new_status,
                    'reason' => $log->reason,
                    'user_name' => $log->user?->name ?? 'Sistem',
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->values(),
            ],
            'couriers' => $couriers,
        ]);
    }

    public function update(UpdateOrderRequest $request, Order $order): RedirectResponse
    {
        try {
            $updated = $this->orderService->updateOrder(
                $order,
                $request->validated(),
                (int) $request->user()->id
            );

            return redirect()
                ->route('orders.edit', $updated->id)
                ->with('success', "Perubahan pada order {$updated->no_pesanan} berhasil disimpan.");
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages([
                'items' => $e->getMessage(),
            ]);
        }
    }
}
