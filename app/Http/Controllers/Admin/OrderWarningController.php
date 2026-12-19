<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderWarningController extends Controller
{
    public function __construct(
        private AuditLogService $auditLogService
    ) {}

    public function index(Request $request): Response
    {
        $storeId = $request->input('store_id', 'all');
        $csId = $request->input('cs_id', 'all');
        $dateFrom = $request->input('date_from', now()->startOfMonth()->toDateString());
        $dateTo = $request->input('date_to', now()->toDateString());
        $tab = $request->input('tab', 'all');

        $baseQuery = Order::query()
            ->with(['store:id,name', 'cs:id,name', 'items.product:id,name'])
            ->where('warning_type', '!=', 'none')
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->when($storeId !== 'all' && $storeId !== '', fn ($q) => $q->where('store_id', (int) $storeId))
            ->when($csId !== 'all' && $csId !== '', fn ($q) => $q->where('cs_id', (int) $csId))
            ->when($dateFrom, fn ($q) => $q->whereDate('tanggal', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('tanggal', '<=', $dateTo));

        $summary = [
            'total' => (clone $baseQuery)->count(),
            'negative_profit' => (clone $baseQuery)->where('warning_type', 'negative_profit')->count(),
            'low_margin' => (clone $baseQuery)->where('warning_type', 'low_margin')->count(),
            'unreviewed' => (clone $baseQuery)->where('is_reviewed_by_admin', false)->count(),
            'total_loss_estimate' => (float) (clone $baseQuery)->where('net_profit', '<', 0)->sum('net_profit'),
        ];

        $listQuery = clone $baseQuery;
        if ($tab === 'negative_profit') {
            $listQuery->where('warning_type', 'negative_profit');
        } elseif ($tab === 'low_margin') {
            $listQuery->where('warning_type', 'low_margin');
        } elseif ($tab === 'unreviewed') {
            $listQuery->where('is_reviewed_by_admin', false);
        }

        $orders = $listQuery
            ->orderByRaw("CASE WHEN warning_type = 'negative_profit' THEN 0 ELSE 1 END")
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Order $order) => [
                'id' => $order->id,
                'no_pesanan' => $order->no_pesanan,
                'store_name' => $order->store?->name ?? '-',
                'cs_name' => $order->cs?->name ?? '-',
                'products_summary' => $order->items->map(fn ($i) => ($i->product?->name ?? 'Produk').' ×'.$i->qty)->implode(', '),
                'total_jual' => (float) $order->total_jual,
                'net_profit' => (float) $order->net_profit,
                'margin_pct' => (float) $order->margin_pct,
                'warning_type' => $order->warning_type,
                'cs_warning_reason' => $order->cs_warning_reason,
                'is_reviewed_by_admin' => (bool) $order->is_reviewed_by_admin,
                'admin_review_notes' => $order->admin_review_notes,
            ]);

        return Inertia::render('Admin/OrderWarnings/Index', [
            'orders' => $orders,
            'summary' => $summary,
            'stores' => Store::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'csUsers' => User::where('role', 'cs')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'store_id' => $storeId,
                'cs_id' => $csId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'tab' => $tab,
            ],
        ]);
    }

    public function review(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'admin_review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $old = [
            'is_reviewed_by_admin' => $order->is_reviewed_by_admin,
            'admin_review_notes' => $order->admin_review_notes,
        ];

        $order->update([
            'is_reviewed_by_admin' => true,
            'admin_review_notes' => $validated['admin_review_notes'] ?? $order->admin_review_notes,
        ]);

        $this->auditLogService->log(
            'tinjau_order_peringatan',
            'orders',
            $order->id,
            $old,
            [
                'is_reviewed_by_admin' => true,
                'admin_review_notes' => $order->admin_review_notes,
            ],
            $validated['admin_review_notes'] ?? 'Ditinjau oleh Admin',
            $request->user()->id
        );

        return back()->with('success', "Order {$order->no_pesanan} ditandai sudah ditinjau.");
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $orders = Order::query()
            ->with(['store:id,name', 'cs:id,name'])
            ->where('warning_type', '!=', 'none')
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->orderByDesc('tanggal')
            ->limit(1000)
            ->get();

        return response()->streamDownload(function () use ($orders) {
            echo "no_pesanan,toko,cs,total_jual,laba,margin_pct,peringatan,alasan_cs,ditinjau\n";
            foreach ($orders as $order) {
                echo implode(',', [
                    $order->no_pesanan,
                    '"'.str_replace('"', '""', $order->store?->name ?? '-').'"',
                    '"'.str_replace('"', '""', $order->cs?->name ?? '-').'"',
                    (int) $order->total_jual,
                    (int) $order->net_profit,
                    $order->margin_pct,
                    $order->warning_type,
                    '"'.str_replace('"', '""', (string) $order->cs_warning_reason).'"',
                    $order->is_reviewed_by_admin ? 'Ya' : 'Belum',
                ])."\n";
            }
        }, 'order_peringatan_'.now()->format('Ymd').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
