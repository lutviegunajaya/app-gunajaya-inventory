<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderStatusLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarehouseQueueService
{
    public function getQueueData(array $filters): array
    {
        $baseQuery = Order::query()
            ->where(function ($q) {
                $q->whereNull('marketplace_status')
                    ->orWhereNotIn('marketplace_status', ['UNPAID', 'CANCELLED']);
            })
            ->with([
                'store:id,name,platform,sync_mode',
                'courier:id,official_name,pickup_sessions,ready_before_minutes',
                'items.product:id,sku,name,barcode,photo_path,location_id,packing_notes',
                'items.product.location:id,code',
            ])
            ->where('status_pesanan', '!=', 'dibatalkan');

        if (! empty($filters['store_id'])) {
            $baseQuery->where('store_id', $filters['store_id']);
        }

        if (! empty($filters['courier_id'])) {
            $baseQuery->where('courier_id', $filters['courier_id']);
        }

        if (! empty($filters['tanggal'])) {
            $baseQuery->whereDate('tanggal', $filters['tanggal']);
        }

        if (! empty($filters['search'])) {
            $like = '%' . mb_strtolower(trim($filters['search'])) . '%';
            $baseQuery->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(no_pesanan) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(COALESCE(no_resi, '')) LIKE ?", [$like]);
            });
        }

        $counts = [
            'all' => (clone $baseQuery)->count(),
            'menunggu_packing' => (clone $baseQuery)->where('status_gudang', 'menunggu_packing')->count(),
            'proses_packing' => (clone $baseQuery)->where('status_gudang', 'proses_packing')->count(),
            'diterima_kurir' => (clone $baseQuery)->where('status_gudang', 'diterima_kurir')->count(),
        ];

        $tab = $filters['status_gudang'] ?? 'all';
        $listQuery = clone $baseQuery;
        if (in_array($tab, ['menunggu_packing', 'proses_packing', 'diterima_kurir'], true)) {
            $listQuery->where('status_gudang', $tab);
        }

        $orders = $listQuery
            ->orderBy('created_at', 'asc')
            ->paginate(50)
            ->withQueryString();

        $nowWib = Carbon::now('Asia/Jakarta');
        $nextSession = $this->resolveNextPickupSession($nowWib);

        $overdueCount = (clone $baseQuery)
            ->whereIn('status_gudang', ['menunggu_packing', 'proses_packing'])
            ->get(['id', 'pickup_session', 'tanggal'])
            ->filter(fn (Order $order) => $this->isOrderNearOrPastSession($order, $nowWib))
            ->count();

        $selectableIds = (clone $baseQuery)
            ->whereIn('status_gudang', ['menunggu_packing', 'proses_packing'])
            ->pluck('id')
            ->values();

        return [
            'orders' => $orders,
            'counts' => $counts,
            'nextSession' => $nextSession,
            'overdueCount' => $overdueCount,
            'selectableIds' => $selectableIds,
        ];
    }

    public function getPickingList(array $orderIds): array
    {
        $orders = Order::query()
            ->whereIn('id', $orderIds)
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->whereIn('status_gudang', ['menunggu_packing', 'proses_packing'])
            ->with([
                'store:id,name,platform,sync_mode',
                'courier:id,official_name',
                'items.product:id,sku,name,photo_path,location_id',
                'items.product.location:id,code',
            ])
            ->orderBy('created_at', 'asc')
            ->get();

        $accumulated = [];
        $totalPcs = 0;

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                $product = $item->product;
                if (! $product) {
                    continue;
                }

                $totalPcs += $item->qty;
                $pid = $product->id;

                if (! isset($accumulated[$pid])) {
                    $accumulated[$pid] = [
                        'product_id' => $pid,
                        'sku' => $product->sku,
                        'name' => $product->name,
                        'photo_path' => $product->photo_path,
                        'rack_code' => $product->location?->code ?? 'Tanpa Rak',
                        'total_qty' => 0,
                    ];
                }

                $accumulated[$pid]['total_qty'] += $item->qty;
            }
        }

        $items = collect($accumulated)
            ->sortBy(fn ($row) => $row['rack_code'] === 'Tanpa Rak' ? 'ZZZZZ' : $row['rack_code'])
            ->values()
            ->all();

        $perOrder = $orders->map(function (Order $order) {
            return [
                'id' => $order->id,
                'no_pesanan' => $order->no_pesanan,
                'store_name' => $order->store?->name ?? '-',
                'courier_name' => $order->courier?->official_name ?? '-',
                'status_gudang' => $order->status_gudang,
                'items' => $order->items->map(fn ($item) => [
                    'sku' => $item->product?->sku ?? '-',
                    'name' => $item->product?->name ?? '-',
                    'rack_code' => $item->product?->location?->code ?? '-',
                    'qty' => $item->qty,
                ])->values()->all(),
            ];
        })->values()->all();

        return [
            'items' => $items,
            'per_order' => $perOrder,
            'summary' => [
                'order_count' => $orders->count(),
                'unique_sku_count' => count($items),
                'total_pcs' => $totalPcs,
            ],
        ];
    }

    public function startPacking(array $orderIds, int $userId): int
    {
        return DB::transaction(function () use ($orderIds, $userId) {
            $orders = Order::query()
                ->whereIn('id', $orderIds)
                ->where('status_pesanan', '!=', 'dibatalkan')
                ->where('status_gudang', 'menunggu_packing')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $updated = 0;

            foreach ($orders as $order) {
                $oldStatus = $order->status_gudang;
                $order->update([
                    'status_gudang' => 'proses_packing',
                    'warehouse_status_changed_at' => now(),
                ]);

                OrderStatusLog::create([
                    'order_id' => $order->id,
                    'track' => 'warehouse',
                    'old_status' => $oldStatus,
                    'new_status' => 'proses_packing',
                    'user_id' => $userId,
                    'reason' => 'Mulai packing dari antrean gudang',
                ]);

                AuditLog::create([
                    'user_id' => $userId,
                    'action' => 'warehouse_start_packing',
                    'table_name' => 'orders',
                    'record_id' => $order->id,
                    'old_values' => ['status_gudang' => $oldStatus],
                    'new_values' => ['status_gudang' => 'proses_packing'],
                    'reason' => 'Mulai packing gudang',
                    'ip_address' => request()?->ip(),
                ]);

                $updated++;
            }

            return $updated;
        });
    }

    public function scanItem(Order $order, string $code, int $userId): array
    {
        $trimmed = trim($code);

        return DB::transaction(function () use ($order, $trimmed, $userId) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->with('store')
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->store?->sync_mode === 'api_active') {
                throw ValidationException::withMessages([
                    'no_resi' => 'Toko ini menggunakan mode API Aktif. Pembaruan nomor resi manual dinonaktifkan.',
                ]);
            }

            if ($lockedOrder->status_pesanan === 'dibatalkan') {
                throw ValidationException::withMessages([
                    'code' => 'Order ini sudah dibatalkan oleh CS.',
                ]);
            }

            if ($lockedOrder->status_gudang === 'diterima_kurir') {
                throw ValidationException::withMessages([
                    'code' => 'Order ini sudah berstatus Diterima Kurir.',
                ]);
            }

            if ($lockedOrder->status_gudang === 'menunggu_packing') {
                $lockedOrder->update([
                    'status_gudang' => 'proses_packing',
                    'warehouse_status_changed_at' => now(),
                ]);

                OrderStatusLog::create([
                    'order_id' => $lockedOrder->id,
                    'track' => 'warehouse',
                    'old_status' => 'menunggu_packing',
                    'new_status' => 'proses_packing',
                    'user_id' => $userId,
                    'reason' => 'Otomatis masuk Proses Packing saat scan barang',
                ]);
            }

            $lockedOrder->load('items.product');

            $matchedItem = $lockedOrder->items->first(function ($item) use ($trimmed) {
                $product = $item->product;
                if (! $product) {
                    return false;
                }

                return strcasecmp((string) $product->barcode, $trimmed) === 0
                    || strcasecmp((string) $product->sku, $trimmed) === 0;
            });

            if (! $matchedItem) {
                return [
                    'ok' => false,
                    'error_type' => 'wrong_item',
                    'message' => "Salah barang: {$trimmed} bukan bagian dari order ini.",
                ];
            }

            if ($matchedItem->scanned_qty >= $matchedItem->qty) {
                return [
                    'ok' => false,
                    'error_type' => 'excess_qty',
                    'message' => "Kelebihan qty: {$matchedItem->product->sku} sudah {$matchedItem->scanned_qty}/{$matchedItem->qty}.",
                ];
            }

            $matchedItem->increment('scanned_qty');
            $matchedItem->refresh();

            return [
                'ok' => true,
                'message' => "{$matchedItem->product->sku} ({$matchedItem->scanned_qty}/{$matchedItem->qty}) cocok.",
                'item_id' => $matchedItem->id,
                'scanned_qty' => $matchedItem->scanned_qty,
            ];
        });
    }

    public function updateTrackingNo(Order $order, string $trackingNo, int $userId): Order
    {
        $cleanTracking = trim($trackingNo);

        return DB::transaction(function () use ($order, $cleanTracking, $userId) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->with('store')
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->store?->sync_mode === 'api_active') {
                throw ValidationException::withMessages([
                    'no_resi' => 'Toko ini menggunakan mode API Aktif. Pembaruan nomor resi manual dinonaktifkan.',
                ]);
            }

            $duplicate = Order::query()
                ->where('no_resi', $cleanTracking)
                ->where('id', '!=', $lockedOrder->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'no_resi' => "Nomor resi {$cleanTracking} sudah digunakan oleh order lain.",
                ]);
            }

            $oldTracking = $lockedOrder->no_resi;
            $lockedOrder->update(['no_resi' => $cleanTracking]);

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'warehouse_update_tracking',
                'table_name' => 'orders',
                'record_id' => $lockedOrder->id,
                'old_values' => ['no_resi' => $oldTracking],
                'new_values' => ['no_resi' => $cleanTracking],
                'reason' => 'Input/scan nomor resi saat packing',
                'ip_address' => request()?->ip(),
            ]);

            return $lockedOrder->fresh();
        });
    }

    public function completePacking(Order $order, ?string $trackingNo, int $userId): Order
    {
        return DB::transaction(function () use ($order, $trackingNo, $userId) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->with(['items', 'store'])
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedOrder->store?->sync_mode, ['api_active', 'hybrid_fallback'], true)) {
                throw ValidationException::withMessages([
                    'status_gudang' => 'Pada mode API Aktif / Hybrid Fallback, status gudang manual hanya mendukung Menunggu Packing dan Proses Packing.',
                ]);
            }

            if ($lockedOrder->status_pesanan === 'dibatalkan') {
                throw ValidationException::withMessages([
                    'order' => 'Order sudah dibatalkan oleh CS.',
                ]);
            }

            $allMatched = $lockedOrder->items->every(fn ($item) => $item->scanned_qty >= $item->qty);
            if (! $allMatched) {
                throw ValidationException::withMessages([
                    'items' => 'Semua barang harus di-scan hingga cocok sebelum menyelesaikan packing.',
                ]);
            }

            $finalTracking = trim((string) ($trackingNo ?: $lockedOrder->no_resi));
            if ($finalTracking === '') {
                throw ValidationException::withMessages([
                    'no_resi' => 'Nomor resi wajib diisi sebelum paket selesai packing.',
                ]);
            }

            if ($finalTracking !== $lockedOrder->no_resi) {
                $duplicate = Order::query()
                    ->where('no_resi', $finalTracking)
                    ->where('id', '!=', $lockedOrder->id)
                    ->exists();

                if ($duplicate) {
                    throw ValidationException::withMessages([
                        'no_resi' => "Nomor resi {$finalTracking} sudah digunakan oleh order lain.",
                    ]);
                }

                $lockedOrder->no_resi = $finalTracking;
            }

            if ($lockedOrder->status_gudang === 'menunggu_packing') {
                $lockedOrder->status_gudang = 'proses_packing';
                $lockedOrder->warehouse_status_changed_at = now();
            }

            $lockedOrder->save();

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'warehouse_complete_packing',
                'table_name' => 'orders',
                'record_id' => $lockedOrder->id,
                'old_values' => null,
                'new_values' => [
                    'status_gudang' => $lockedOrder->status_gudang,
                    'no_resi' => $lockedOrder->no_resi,
                ],
                'reason' => 'Selesai packing, menunggu serah terima kurir',
                'ip_address' => request()?->ip(),
            ]);

            return $lockedOrder;
        });
    }

    private function resolveNextPickupSession(Carbon $nowWib): array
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

    private function isOrderNearOrPastSession(Order $order, Carbon $nowWib): bool
    {
        if (! $order->pickup_session || ! $order->tanggal) {
            return false;
        }

        [$h, $m] = array_pad(explode(':', str_replace('.', ':', $order->pickup_session)), 2, '0');
        $sessionTime = Carbon::parse($order->tanggal->format('Y-m-d'), 'Asia/Jakarta')
            ->setTime((int) $h, (int) $m, 0);

        return $nowWib->greaterThanOrEqualTo($sessionTime->copy()->subMinutes(60));
    }
}
