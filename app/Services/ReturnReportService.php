<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Order;
use App\Models\OrderReturn;
use Carbon\Carbon;

class ReturnReportService
{
    public function getReportData(array $filters): array
    {
        $startDate = $filters['start_date'] ?? now()->subDays(6)->toDateString();
        $endDate = $filters['end_date'] ?? now()->toDateString();
        $storeId = ! empty($filters['store_id']) ? (int) $filters['store_id'] : null;
        $platform = ! empty($filters['platform']) ? (string) $filters['platform'] : null;

        $provisionalDays = (int) (AppSetting::where('key', 'return_provisional_days')->value('value') ?? 20);
        $provisionalStart = now()->subDays($provisionalDays)->toDateString();
        $isProvisional = $endDate >= $provisionalStart;

        $orderQuery = Order::query()
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->when($platform, fn ($q) => $q->whereHas('store', fn ($sq) => $sq->where('platform', $platform)));

        $totalDeliveredOrders = (clone $orderQuery)
            ->whereIn('marketplace_status', ['sedang_dikirim', 'pesanan_selesai', 'retur'])
            ->count();

        $returns = OrderReturn::query()
            ->with(['order.store:id,name,platform'])
            ->whereHas('order', function ($q) use ($startDate, $endDate, $storeId, $platform) {
                $q->whereBetween('tanggal', [$startDate, $endDate])
                    ->when($storeId, fn ($sq) => $sq->where('store_id', $storeId))
                    ->when($platform, fn ($sq) => $sq->whereHas('store', fn ($stq) => $stq->where('platform', $platform)));
            })
            ->get();

        $returnCount = $returns->count();
        $returnRatePct = $totalDeliveredOrders > 0 ? round(($returnCount / $totalDeliveredOrders) * 100, 1) : 0.0;

        $returnValue = (float) $returns->sum(fn (OrderReturn $r) => (float) ($r->order?->total_price ?? 0));
        $hppLoss = (float) $returns->sum('hpp_loss');
        $packingLoss = (float) $returns->sum('packing_loss');
        $shippingLoss = (float) $returns->sum('shipping_loss');
        $missingShippingCount = $returns->where('shipping_bearer', 'seller')->where('is_shipping_cost_missing', true)->count();

        $packingErrorReasons = [
            'Salah kirim variasi atau ukuran',
            'Barang kurang atau tidak lengkap',
        ];
        $packingErrorCount = $returns->filter(fn (OrderReturn $r) => in_array($r->reason, $packingErrorReasons, true))->count();
        $packingErrorPct = $totalDeliveredOrders > 0 ? round(($packingErrorCount / $totalDeliveredOrders) * 100, 1) : 0.0;

        $conditionCounts = [
            'sellable' => $returns->where('condition', 'sellable')->count(),
            'unsellable' => $returns->where('condition', 'unsellable')->count(),
            'partial' => $returns->where('condition', 'partial')->count(),
            'lost' => $returns->where('condition', 'lost')->count(),
            'pending' => $returns->where('condition', 'pending')->count(),
        ];

        $byReason = $returns->groupBy('reason')->map(function ($group, $reason) {
            return [
                'reason' => $reason,
                'order_count' => $group->count(),
                'return_value' => (float) $group->sum(fn (OrderReturn $r) => (float) ($r->order?->total_price ?? 0)),
                'shipping_loss' => (float) $group->sum('shipping_loss'),
                'missing_shipping_count' => $group->where('shipping_bearer', 'seller')->where('is_shipping_cost_missing', true)->count(),
            ];
        })->values()->all();

        $byStore = $returns->groupBy(fn (OrderReturn $r) => $r->order?->store?->id ?? 0)->map(function ($group) {
            $storeName = $group->first()?->order?->store?->name ?? 'Tanpa Toko';
            $hpp = (float) $group->sum('hpp_loss');
            $packing = (float) $group->sum('packing_loss');
            $shipping = (float) $group->sum('shipping_loss');

            return [
                'store_name' => $storeName,
                'order_count' => $group->count(),
                'hpp_loss' => $hpp,
                'packing_loss' => $packing,
                'shipping_loss' => $shipping,
                'total_loss' => $hpp + $packing + $shipping,
            ];
        })->sortByDesc('order_count')->values()->all();

        $avgPackingFee = $returnCount > 0 ? round($packingLoss / $returnCount) : 600;

        return [
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'store_id' => $storeId,
                'platform' => $platform,
            ],
            'is_provisional' => $isProvisional,
            'provisional_label' => $isProvisional
                ? 'Sementara: '.Carbon::parse($provisionalStart)->translatedFormat('d M').' sampai '.Carbon::parse($endDate)->translatedFormat('d M')
                : null,
            'summary' => [
                'return_count' => $returnCount,
                'total_delivered_orders' => $totalDeliveredOrders,
                'return_rate_pct' => $returnRatePct,
                'return_value' => $returnValue,
                'hpp_loss' => $hppLoss,
                'packing_loss' => $packingLoss,
                'avg_packing_fee' => $avgPackingFee,
                'shipping_loss' => $shippingLoss,
                'missing_shipping_count' => $missingShippingCount,
                'packing_error_count' => $packingErrorCount,
                'packing_error_pct' => $packingErrorPct,
            ],
            'condition_counts' => $conditionCounts,
            'by_reason' => $byReason,
            'by_store' => $byStore,
        ];
    }
}
