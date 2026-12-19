<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreOrderCorrectionRequest;
use App\Models\Order;
use App\Models\Product;
use App\Services\OrderCorrectionService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class OrderCorrectionController extends Controller
{
    public function __construct(
        private OrderCorrectionService $correctionService
    ) {}

    public function show(Order $order): Response
    {
        $order->load(['store:id,name,platform', 'cs:id,name', 'items.product:id,name,sku,hpp', 'orderReturn']);

        return Inertia::render('Admin/OrderCorrection/Show', [
            'order' => [
                'id' => $order->id,
                'no_pesanan' => $order->no_pesanan,
                'store_name' => $order->store?->name ?? '-',
                'platform' => $order->store?->platform ?? 'other',
                'cs_name' => $order->cs?->name ?? '-',
                'status_gudang' => $order->status_gudang,
                'status_pesanan' => $order->status_pesanan,
                'total_jual' => (float) $order->total_jual,
                'items' => $order->items->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'product_name' => $item->product?->name ?? 'Produk',
                    'sku' => $item->product?->sku ?? '-',
                    'qty' => (int) $item->qty,
                    'selling_price_per_pcs' => (float) $item->harga_jual_per_pcs,
                    'hpp_snapshot' => (float) $item->hpp_snapshot,
                ]),
                'order_return' => $order->orderReturn ? [
                    'shipping_bearer' => $order->orderReturn->shipping_bearer,
                    'return_shipping_cost' => $order->orderReturn->return_shipping_cost !== null ? (float) $order->orderReturn->return_shipping_cost : null,
                ] : null,
            ],
            'products' => Product::where('is_active', true)->orderBy('name')->get(['id', 'name', 'sku', 'hpp']),
        ]);
    }

    public function store(StoreOrderCorrectionRequest $request, Order $order): RedirectResponse
    {
        $this->correctionService->apply($order, $request->validated(), $request->user());

        return redirect()->route('sales.index')
            ->with('success', "Koreksi order {$order->no_pesanan} berhasil disimpan dan dicatat ke audit log.");
    }
}
