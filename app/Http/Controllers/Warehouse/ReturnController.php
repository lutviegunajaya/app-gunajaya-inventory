<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Http\Requests\Warehouse\ConfirmReturnRequest;
use App\Http\Requests\Warehouse\InspectReturnRequest;
use App\Models\OrderReturn;
use App\Services\ReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReturnController extends Controller
{
    public function __construct(
        private ReturnService $returnService
    ) {}

    public function index(Request $request): Response
    {
        $tab = $request->input('tab', 'pending');
        $dateFrom = trim((string) $request->input('date_from', '')) ?: now()->subDays(29)->toDateString();
        $dateTo = trim((string) $request->input('date_to', '')) ?: now()->toDateString();

        $baseQuery = OrderReturn::query()
            ->with(['order.store:id,name', 'order.items.product:id,name,sku'])
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo);

        $counts = [
            'pending' => (clone $baseQuery)->where('condition', 'pending')->count(),
            'confirmed' => (clone $baseQuery)->whereIn('condition', ['sellable', 'unsellable', 'partial'])->count(),
            'lost' => (clone $baseQuery)->where('condition', 'lost')->count(),
        ];

        $listQuery = clone $baseQuery;
        if ($tab === 'confirmed') {
            $listQuery->whereIn('condition', ['sellable', 'unsellable', 'partial']);
        } elseif ($tab === 'lost') {
            $listQuery->where('condition', 'lost');
        } else {
            $listQuery->where('condition', 'pending');
        }

        $returns = $listQuery
            ->orderByDesc('created_at')
            ->paginate(50)
            ->withQueryString()
            ->through(function (OrderReturn $ret) {
                $order = $ret->order;
                $ageDays = $ret->created_at ? (int) $ret->created_at->diffInDays(now()) : 0;

                return [
                    'id' => $ret->id,
                    'order_id' => $ret->order_id,
                    'no_pesanan' => $order?->no_pesanan ?? '-',
                    'store_name' => $order?->store?->name ?? '-',
                    'reason' => $ret->reason,
                    'shipping_bearer' => $ret->shipping_bearer,
                    'no_resi' => $order?->no_resi ?? '-',
                    'age_days' => $ageDays,
                    'condition' => $ret->condition,
                    'items_summary' => $order?->items->map(fn ($i) => ($i->product?->name ?? 'Produk').' × '.$i->qty.' ('.($i->product?->sku ?? '-').')')->implode(', ') ?? '-',
                ];
            });

        return Inertia::render('Warehouse/Returns/Index', [
            'returns' => $returns,
            'counts' => $counts,
            'tab' => $tab,
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }

    public function confirm(ConfirmReturnRequest $request, OrderReturn $orderReturn): RedirectResponse
    {
        $this->returnService->confirmCondition(
            $orderReturn,
            $request->validated('condition'),
            $request->user()
        );

        return back()->with('success', 'Kondisi barang retur berhasil dikonfirmasi.');
    }

    public function inspect(OrderReturn $orderReturn): Response
    {
        $orderReturn->load([
            'order.store:id,name',
            'order.items.product.location:id,code',
            'items',
        ]);

        $order = $orderReturn->order;
        $draft = $orderReturn->draft_data;
        $draftItems = collect($draft['items'] ?? [])->keyBy('order_item_id');

        return Inertia::render('Warehouse/Returns/Inspect', [
            'orderReturn' => [
                'id' => $orderReturn->id,
                'code' => 'RT-'.($orderReturn->created_at?->format('ym') ?? now()->format('ym')).'-'.str_pad((string) $orderReturn->id, 3, '0', STR_PAD_LEFT),
                'order_id' => $orderReturn->order_id,
                'no_pesanan' => $order?->no_pesanan ?? '-',
                'store_name' => $order?->store?->name ?? '-',
                'reason' => $orderReturn->reason,
                'condition' => $orderReturn->condition,
                'shipping_bearer' => $orderReturn->shipping_bearer,
                'return_shipping_cost' => (float) ($orderReturn->return_shipping_cost ?? 0),
                'is_shipping_cost_missing' => (bool) $orderReturn->is_shipping_cost_missing,
                'packing_fee_snapshot' => (float) ($order?->packing_fee_snapshot ?? 0),
                'evidence_paths' => $orderReturn->evidence_paths ?? [],
                'notes' => $orderReturn->notes ?? '',
                'decision' => $draft['decision'] ?? ($orderReturn->condition !== 'pending' ? $orderReturn->condition : 'partial'),
                'items' => $order?->items->map(function ($item) use ($draftItems, $orderReturn) {
                    $savedItem = $orderReturn->items->firstWhere('order_item_id', $item->id);
                    $draftItem = $draftItems->get($item->id);

                    return [
                        'order_item_id' => $item->id,
                        'product_id' => $item->product_id,
                        'product_name' => $item->product?->name ?? 'Produk',
                        'sku' => $item->product?->sku ?? '-',
                        'location_code' => $item->product?->location?->code ?? '-',
                        'qty_order' => (int) $item->qty,
                        'qty_returned' => (int) ($savedItem?->qty_returned ?? $draftItem['qty_returned'] ?? $item->qty),
                        'condition' => $savedItem?->condition ?? $draftItem['condition'] ?? 'sellable',
                        'hpp_snapshot' => (float) $item->hpp_snapshot,
                    ];
                })->values() ?? [],
            ],
        ]);
    }

    public function storeInspection(InspectReturnRequest $request, OrderReturn $orderReturn): RedirectResponse
    {
        $validated = $request->validated();
        $files = $request->file('evidences', []);

        if ($validated['action'] === 'draft') {
            $this->returnService->saveDraft($orderReturn, $validated, $files, $request->user());

            return back()->with('success', 'Draf pemeriksaan retur berhasil disimpan.');
        }

        $this->returnService->confirmInspection($orderReturn, $validated, $files, $request->user());

        return redirect()
            ->route('warehouse.returns.index')
            ->with('success', 'Pemeriksaan retur lengkap berhasil dikonfirmasi.');
    }
}
