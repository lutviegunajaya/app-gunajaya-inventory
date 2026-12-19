<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Http\Requests\Warehouse\ConfirmReturnRequest;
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

        $baseQuery = OrderReturn::query()
            ->with(['order.store:id,name', 'order.items.product:id,name,sku']);

        $counts = [
            'pending' => (clone $baseQuery)->where('condition', 'pending')->count(),
            'confirmed' => (clone $baseQuery)->whereIn('condition', ['sellable', 'unsellable'])->count(),
            'lost' => (clone $baseQuery)->where('condition', 'lost')->count(),
        ];

        $listQuery = clone $baseQuery;
        if ($tab === 'confirmed') {
            $listQuery->whereIn('condition', ['sellable', 'unsellable']);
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
}
