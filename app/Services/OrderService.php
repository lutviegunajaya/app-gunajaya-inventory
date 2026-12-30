<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\Courier;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusLog;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        protected PricingService $pricingService,
        protected ProfitCalculatorService $profitCalculator,
        protected AuditLogService $auditLog,
    ) {}

    /**
     * Create a new CS order with row-locked stock reservation and immutable fee/HPP snapshots (PRD 5.1).
     *
     * @param  array{
     *     store_id: int,
     *     no_pesanan: string,
     *     nama_penerima: string,
     *     courier_id: int,
     *     no_resi?: string|null,
     *     catatan?: string|null,
     *     cs_warning_reason?: string|null,
     *     tanggal?: string|null,
     *     items: list<array{product_id: int, qty: int, harga_jual_per_pcs: float}>
     * }  $data
     */
    public function createOrder(
        array $data,
        int $actorId,
        bool $adminOverride = false,
        ?string $overrideReason = null,
    ): Order {
        $order = DB::transaction(function () use ($data, $actorId, $adminOverride, $overrideReason): Order {
            $storeId = (int) $data['store_id'];
            $noPesanan = trim((string) $data['no_pesanan']);

            if (empty($data['_skip_sync_mode_check'])) {
                $store = Store::query()->findOrFail($storeId);
                $dataSource = (string) ($data['data_source'] ?? 'manual_input');

                if ($store->sync_mode === 'api_active' && in_array($dataSource, ['manual_input', 'csv_import'], true)) {
                    $actor = User::query()->find($actorId);

                    if (! $adminOverride || $actor?->role !== 'admin') {
                        throw ValidationException::withMessages([
                            'sync_mode' => "Toko {$store->name} sedang dalam mode API Aktif. Input manual/CSV dikunci untuk mencegah duplikasi.",
                        ]);
                    }

                    if (trim((string) $overrideReason) === '') {
                        throw ValidationException::withMessages([
                            'override_reason' => 'Alasan override wajib diisi saat Admin melakukan input manual/CSV pada toko mode API Aktif.',
                        ]);
                    }

                    $this->auditLog->log(
                        action: 'dual_mode_override',
                        tableName: 'stores',
                        recordId: $store->id,
                        oldValues: ['sync_mode' => $store->sync_mode],
                        newValues: ['data_source' => $dataSource],
                        reason: trim((string) $overrideReason),
                        userId: $actor->id,
                    );
                }
            }
            $noResi = isset($data['no_resi']) && trim((string) $data['no_resi']) !== ''
                ? trim((string) $data['no_resi'])
                : null;

            $existing = Order::withoutGlobalScope('store')
                ->where('store_id', $storeId)
                ->where('no_pesanan', $noPesanan)
                ->first();

            if ($existing) {
                throw ValidationException::withMessages([
                    'no_pesanan' => "No. pesanan {$noPesanan} sudah ada di toko ini (Order #{$existing->id}).",
                ]);
            }

            if ($noResi !== null) {
                $existingResi = Order::withoutGlobalScope('store')
                    ->where('no_resi', $noResi)
                    ->first();

                if ($existingResi) {
                    throw ValidationException::withMessages([
                        'no_resi' => "No. resi {$noResi} sudah digunakan oleh pesanan {$existingResi->no_pesanan}.",
                    ]);
                }
            }

            $groupedQty = [];
            foreach ($data['items'] as $item) {
                $pid = (int) $item['product_id'];
                $groupedQty[$pid] = ($groupedQty[$pid] ?? 0) + (int) $item['qty'];
            }

            $productIds = array_keys($groupedQty);
            sort($productIds);

            $products = Product::query()
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($productIds as $pid) {
                $product = $products->get($pid);
                $qty = $groupedQty[$pid];

                if (! $product) {
                    throw ValidationException::withMessages([
                        'items' => "Produk ID {$pid} tidak ditemukan.",
                    ]);
                }

                if (! $product->is_active) {
                    throw new InsufficientStockException(
                        $product->sku,
                        0,
                        $qty,
                        "Produk {$product->sku} sedang nonaktif dan tidak dapat diorder."
                    );
                }

                $available = $product->stock_physical - $product->stock_reserved;
                if ($available < $qty) {
                    throw new InsufficientStockException($product->sku, max(0, $available), $qty);
                }
            }

            $totalJual = 0.0;
            $totalHpp = 0.0;
            $itemsToCreate = [];

            foreach ($data['items'] as $item) {
                $pid = (int) $item['product_id'];
                $qty = (int) $item['qty'];
                $hargaJual = round((float) $item['harga_jual_per_pcs'], 2);
                $product = $products->get($pid);
                $hppSnapshot = round((float) $product->hpp, 2);
                $subtotal = round($hargaJual * $qty, 2);

                $totalJual += $subtotal;
                $totalHpp += round($hppSnapshot * $qty, 2);

                $itemsToCreate[] = [
                    'product_id' => $pid,
                    'qty' => $qty,
                    'harga_jual_per_pcs' => $hargaJual,
                    'hpp_snapshot' => $hppSnapshot,
                    'subtotal' => $subtotal,
                    'scanned_qty' => 0,
                ];
            }

            $fee = $this->pricingService->getActiveFeeSetting($storeId);
            $feeSnapshot = $this->profitCalculator->buildFeeSnapshot($fee);

            $profit = $this->profitCalculator->calculate(
                totalJual: $totalJual,
                totalHpp: $totalHpp,
                platformFeePct: (float) $feeSnapshot['platform_fee_pct_snapshot'],
                marketplaceFixedFee: (float) $feeSnapshot['marketplace_fixed_fee_snapshot'],
                packingFee: (float) $feeSnapshot['packing_fee_snapshot'],
                adBenchmarkPct: (float) $feeSnapshot['ad_benchmark_pct_snapshot'],
                returnBenchmarkPct: (float) $feeSnapshot['return_benchmark_pct_snapshot'],
                targetMarginPct: (float) $feeSnapshot['target_margin_pct_snapshot'],
            );

            $warningReason = isset($data['cs_warning_reason'])
                ? trim((string) $data['cs_warning_reason'])
                : null;

            if ($profit['warning_type'] === 'negative_profit' && ($warningReason === null || $warningReason === '')) {
                throw ValidationException::withMessages([
                    'cs_warning_reason' => 'Laba negatif. Alasan wajib diisi sebelum order dapat disimpan.',
                ]);
            }

            $courier = Courier::query()->find((int) $data['courier_id']);
            $pickupSession = $courier && is_array($courier->pickup_sessions) && count($courier->pickup_sessions) > 0
                ? (string) $courier->pickup_sessions[0]
                : null;

            $now = now();
            $order = Order::create([
                'store_id' => $storeId,
                'cs_id' => $actorId,
                'courier_id' => (int) $data['courier_id'],
                'no_pesanan' => $noPesanan,
                'tanggal' => $data['tanggal'] ?? now('Asia/Jakarta')->toDateString(),
                'nama_penerima' => trim((string) $data['nama_penerima']),
                'no_resi' => $noResi,
                'catatan' => isset($data['catatan']) && trim((string) $data['catatan']) !== ''
                    ? mb_substr(trim((string) $data['catatan']), 0, 200)
                    : null,
                'status_gudang' => 'menunggu_packing',
                'status_pesanan' => 'sedang_diproses',
                'pickup_session' => $pickupSession,
                'warehouse_status_changed_at' => $now,
                'marketplace_status_changed_at' => $now,
                ...$feeSnapshot,
                'total_jual' => $profit['total_jual'],
                'total_hpp' => $profit['total_hpp'],
                'platform_fee_amount' => $profit['platform_fee_amount'],
                'ad_cost_allocated' => 0,
                'is_ad_synced' => false,
                'return_loss_total' => 0,
                'net_profit' => $profit['net_profit'],
                'margin_pct' => $profit['margin_pct'],
                'warning_type' => $profit['warning_type'],
                'cs_warning_reason' => $warningReason,
            ]);

            foreach ($itemsToCreate as $itemRow) {
                $order->items()->create($itemRow);
            }

            // Reserve stock & record stock movements inside the same transaction
            foreach ($productIds as $pid) {
                $product = $products->get($pid);
                $qty = $groupedQty[$pid];
                $product->stock_reserved += $qty;
                $product->save();

                StockMovement::create([
                    'product_id' => $product->id,
                    'type' => 'reserved',
                    'qty' => $qty,
                    'balance_physical_after' => $product->stock_physical,
                    'balance_reserved_after' => $product->stock_reserved,
                    'reference_type' => Order::class,
                    'reference_id' => $order->id,
                    'user_id' => $actorId,
                    'reason' => "Reservasi order {$order->no_pesanan}",
                    'created_at' => $now,
                ]);
            }

            OrderStatusLog::create([
                'order_id' => $order->id,
                'track' => 'warehouse',
                'old_status' => null,
                'new_status' => 'menunggu_packing',
                'user_id' => $actorId,
                'reason' => 'Order dibuat',
                'created_at' => $now,
            ]);

            OrderStatusLog::create([
                'order_id' => $order->id,
                'track' => 'marketplace',
                'old_status' => null,
                'new_status' => 'sedang_diproses',
                'user_id' => $actorId,
                'reason' => 'Order dibuat',
                'created_at' => $now,
            ]);

            $this->auditLog->log(
                action: 'order.created',
                tableName: 'orders',
                recordId: $order->id,
                oldValues: null,
                newValues: [
                    'store_id' => $order->store_id,
                    'no_pesanan' => $order->no_pesanan,
                    'total_jual' => (float) $order->total_jual,
                    'total_hpp' => (float) $order->total_hpp,
                    'net_profit' => (float) $order->net_profit,
                    'warning_type' => $order->warning_type,
                ],
                reason: $warningReason,
                userId: $actorId,
            );

            return $order->load(['items.product', 'store', 'courier']);
        });

        app(CacheInvalidationService::class)->invalidateOrders();

        return $order;
    }

    /**
     * Edit an existing order before Proses Packing (PRD 5.1 / Layar 35).
     * Existing items keep their original hpp_snapshot; newly added items take active product HPP.
     *
     * @param  array{
     *     nama_penerima: string,
     *     courier_id: int,
     *     no_resi?: string|null,
     *     catatan?: string|null,
     *     edit_reason: string,
     *     cs_warning_reason?: string|null,
     *     items: list<array{product_id: int, qty: int, harga_jual_per_pcs: float}>
     * }  $data
     */
    public function updateOrder(Order $order, array $data, int $actorId): Order
    {
        $updated = DB::transaction(function () use ($order, $data, $actorId): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::withoutGlobalScope('store')
                ->where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status_gudang !== 'menunggu_packing' || $lockedOrder->status_pesanan !== 'sedang_diproses') {
                throw ValidationException::withMessages([
                    'order' => 'Order tidak dapat diedit karena sudah masuk Proses Packing atau statusnya berubah.',
                ]);
            }

            $noResi = isset($data['no_resi']) && trim((string) $data['no_resi']) !== ''
                ? trim((string) $data['no_resi'])
                : null;

            if ($noResi !== null) {
                $existingResi = Order::withoutGlobalScope('store')
                    ->where('no_resi', $noResi)
                    ->where('id', '!=', $lockedOrder->id)
                    ->first();

                if ($existingResi) {
                    throw ValidationException::withMessages([
                        'no_resi' => "No. resi {$noResi} sudah digunakan oleh pesanan {$existingResi->no_pesanan}.",
                    ]);
                }
            }

            $lockedOrder->load('items');
            $oldItems = $lockedOrder->items;
            $oldSnapshotMap = [];
            $oldQtyMap = [];
            foreach ($oldItems as $oldItem) {
                $pid = (int) $oldItem->product_id;
                $oldSnapshotMap[$pid] = (float) $oldItem->hpp_snapshot;
                $oldQtyMap[$pid] = ($oldQtyMap[$pid] ?? 0) + (int) $oldItem->qty;
            }

            $newQtyMap = [];
            foreach ($data['items'] as $newItem) {
                $pid = (int) $newItem['product_id'];
                $newQtyMap[$pid] = ($newQtyMap[$pid] ?? 0) + (int) $newItem['qty'];
            }

            $allProductIds = array_values(array_unique(array_merge(array_keys($oldQtyMap), array_keys($newQtyMap))));
            sort($allProductIds);

            $products = Product::query()
                ->whereIn('id', $allProductIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Validate stock delta for added / increased items
            foreach ($allProductIds as $pid) {
                $oldQty = $oldQtyMap[$pid] ?? 0;
                $newQty = $newQtyMap[$pid] ?? 0;
                $delta = $newQty - $oldQty;

                if ($delta > 0) {
                    $product = $products->get($pid);
                    if (! $product) {
                        throw ValidationException::withMessages([
                            'items' => "Produk ID {$pid} tidak ditemukan.",
                        ]);
                    }
                    if (! $product->is_active) {
                        throw new InsufficientStockException(
                            $product->sku,
                            0,
                            $delta,
                            "Produk {$product->sku} sedang nonaktif dan tidak dapat ditambahkan."
                        );
                    }
                    $available = $product->stock_physical - $product->stock_reserved;
                    if ($available < $delta) {
                        throw new InsufficientStockException($product->sku, max(0, $available), $delta);
                    }
                }
            }

            $oldValues = [
                'nama_penerima' => $lockedOrder->nama_penerima,
                'courier_id' => $lockedOrder->courier_id,
                'no_resi' => $lockedOrder->no_resi,
                'total_jual' => (float) $lockedOrder->total_jual,
                'total_hpp' => (float) $lockedOrder->total_hpp,
                'net_profit' => (float) $lockedOrder->net_profit,
                'items' => $oldItems->map(fn (OrderItem $i) => [
                    'product_id' => $i->product_id,
                    'qty' => $i->qty,
                    'harga_jual_per_pcs' => (float) $i->harga_jual_per_pcs,
                    'hpp_snapshot' => (float) $i->hpp_snapshot,
                ])->all(),
            ];

            $now = now();

            // Apply stock reservation deltas
            foreach ($allProductIds as $pid) {
                $oldQty = $oldQtyMap[$pid] ?? 0;
                $newQty = $newQtyMap[$pid] ?? 0;
                $delta = $newQty - $oldQty;
                $product = $products->get($pid);

                if (! $product || $delta === 0) {
                    continue;
                }

                if ($delta > 0) {
                    $product->stock_reserved += $delta;
                    $product->save();

                    StockMovement::create([
                        'product_id' => $product->id,
                        'type' => 'reserved',
                        'qty' => $delta,
                        'balance_physical_after' => $product->stock_physical,
                        'balance_reserved_after' => $product->stock_reserved,
                        'reference_type' => Order::class,
                        'reference_id' => $lockedOrder->id,
                        'user_id' => $actorId,
                        'reason' => "Edit order {$lockedOrder->no_pesanan}: {$data['edit_reason']}",
                        'created_at' => $now,
                    ]);
                } else {
                    $releaseQty = min(abs($delta), $product->stock_reserved);
                    $product->stock_reserved = max(0, $product->stock_reserved - $releaseQty);
                    $product->save();

                    StockMovement::create([
                        'product_id' => $product->id,
                        'type' => 'released',
                        'qty' => -$releaseQty,
                        'balance_physical_after' => $product->stock_physical,
                        'balance_reserved_after' => $product->stock_reserved,
                        'reference_type' => Order::class,
                        'reference_id' => $lockedOrder->id,
                        'user_id' => $actorId,
                        'reason' => "Edit order {$lockedOrder->no_pesanan}: {$data['edit_reason']}",
                        'created_at' => $now,
                    ]);
                }
            }

            // Rebuild items: existing items preserve hpp_snapshot, new items use active product HPP
            $totalJual = 0.0;
            $totalHpp = 0.0;
            $newItemsData = [];

            foreach ($data['items'] as $item) {
                $pid = (int) $item['product_id'];
                $qty = (int) $item['qty'];
                $hargaJual = round((float) $item['harga_jual_per_pcs'], 2);
                $product = $products->get($pid);

                $hppSnapshot = array_key_exists($pid, $oldSnapshotMap)
                    ? $oldSnapshotMap[$pid]
                    : round((float) $product->hpp, 2);

                $subtotal = round($hargaJual * $qty, 2);
                $totalJual += $subtotal;
                $totalHpp += round($hppSnapshot * $qty, 2);

                $newItemsData[] = [
                    'product_id' => $pid,
                    'qty' => $qty,
                    'harga_jual_per_pcs' => $hargaJual,
                    'hpp_snapshot' => $hppSnapshot,
                    'subtotal' => $subtotal,
                    'scanned_qty' => 0,
                ];
            }

            $profit = $this->profitCalculator->recalculateOrder($lockedOrder, $totalJual, $totalHpp);
            $warningReason = isset($data['cs_warning_reason']) && trim((string) $data['cs_warning_reason']) !== ''
                ? trim((string) $data['cs_warning_reason'])
                : $lockedOrder->cs_warning_reason;

            if ($profit['warning_type'] === 'negative_profit' && ($warningReason === null || trim($warningReason) === '')) {
                throw ValidationException::withMessages([
                    'cs_warning_reason' => 'Laba negatif. Alasan wajib diisi sebelum perubahan disimpan.',
                ]);
            }

            $lockedOrder->items()->delete();
            foreach ($newItemsData as $itemRow) {
                $lockedOrder->items()->create($itemRow);
            }

            $lockedOrder->update([
                'nama_penerima' => trim((string) $data['nama_penerima']),
                'courier_id' => (int) $data['courier_id'],
                'no_resi' => $noResi,
                'catatan' => isset($data['catatan']) && trim((string) $data['catatan']) !== ''
                    ? mb_substr(trim((string) $data['catatan']), 0, 200)
                    : null,
                'total_jual' => $profit['total_jual'],
                'total_hpp' => $profit['total_hpp'],
                'platform_fee_amount' => $profit['platform_fee_amount'],
                'net_profit' => $profit['net_profit'],
                'margin_pct' => $profit['margin_pct'],
                'warning_type' => $profit['warning_type'],
                'cs_warning_reason' => $profit['warning_type'] === 'negative_profit' ? $warningReason : null,
            ]);

            OrderStatusLog::create([
                'order_id' => $lockedOrder->id,
                'track' => 'marketplace',
                'old_status' => $lockedOrder->status_pesanan,
                'new_status' => $lockedOrder->status_pesanan,
                'user_id' => $actorId,
                'reason' => 'Edit order: '.trim((string) $data['edit_reason']),
                'created_at' => $now,
            ]);

            $this->auditLog->log(
                action: 'order.updated',
                tableName: 'orders',
                recordId: $lockedOrder->id,
                oldValues: $oldValues,
                newValues: [
                    'nama_penerima' => $lockedOrder->nama_penerima,
                    'courier_id' => $lockedOrder->courier_id,
                    'no_resi' => $lockedOrder->no_resi,
                    'total_jual' => (float) $lockedOrder->total_jual,
                    'total_hpp' => (float) $lockedOrder->total_hpp,
                    'net_profit' => (float) $lockedOrder->net_profit,
                    'items' => $newItemsData,
                ],
                reason: trim((string) $data['edit_reason']),
                userId: $actorId,
            );

            return $lockedOrder->load(['items.product', 'store', 'courier', 'statusLogs.user']);
        });

        app(CacheInvalidationService::class)->invalidateOrders();

        return $updated;
    }
}
