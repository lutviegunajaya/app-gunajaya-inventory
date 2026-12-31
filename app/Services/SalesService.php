<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\OrderStatusLog;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesService
{
    public function __construct(
        private AuditLogService $auditLogService,
        private ProfitCalculatorService $profitCalculator
    ) {}

    /**
     * Ubah status pesanan marketplace (single atau dari bulk action).
     */
    public function updateOrderStatus(Order $order, string $newStatus, ?string $reason, User $user): Order
    {
        try {
            $updated = DB::transaction(function () use ($order, $newStatus, $reason, $user) {
            $order = Order::with(['items', 'store'])->lockForUpdate()->findOrFail($order->id);
            $oldStatus = $order->status_pesanan;
            $syncMode = $order->store?->sync_mode ?? 'manual_only';
            $allowArrangeShipment = (bool) ($order->store?->allow_api_arrange_shipment ?? false);
            $isLimitedFallbackArrange = in_array($syncMode, ['api_active', 'hybrid_fallback'], true)
                && ! $allowArrangeShipment
                && ! ($order->label_locked ?? false)
                && $oldStatus === 'perlu_diproses'
                && $newStatus === 'sedang_diproses';

            if ($syncMode === 'api_active') {
                if ($user->role !== 'admin' && ! $isLimitedFallbackArrange) {
                    $this->auditLogService->log(
                        'order.status_update_rejected',
                        'orders',
                        $order->id,
                        ['status_pesanan' => $oldStatus],
                        ['status_pesanan' => $newStatus],
                        'Ditolak: toko mode API Aktif (non-admin)',
                        $user->id
                    );
                    throw ValidationException::withMessages([
                        'status' => 'Toko ini menggunakan mode API Aktif. Pembaruan status manual dinonaktifkan karena status mengikuti API.',
                    ]);
                }

                if ($user->role === 'admin' && trim((string) $reason) === '') {
                    throw ValidationException::withMessages([
                        'reason' => 'Override Admin pada mode API Aktif wajib menyertakan alasan untuk audit log.',
                    ]);
                }
            }

            if (in_array($syncMode, ['api_active', 'hybrid_fallback'], true) && ! $allowArrangeShipment && $user->role !== 'admin') {
                if ($oldStatus === 'perlu_diproses' && $newStatus !== 'sedang_diproses') {
                    throw ValidationException::withMessages([
                        'status' => 'Transisi manual terbatas hanya diizinkan dari Perlu Diproses ke Sedang Diproses.',
                    ]);
                }
            }

            if ($oldStatus === $newStatus) {
                return $order;
            }

            // Validasi aturan bisnis untuk non-admin (CS)
            if ($user->role !== 'admin') {
                if ($oldStatus === 'dibatalkan' || ($order->label_locked ?? false)) {
                    $this->auditLogService->log(
                        'order.status_update_rejected',
                        'orders',
                        $order->id,
                        ['status_pesanan' => $oldStatus, 'label_locked' => (bool) $order->label_locked],
                        ['status_pesanan' => $newStatus],
                        'Ditolak: order sudah dibatalkan atau label_locked',
                        $user->id
                    );
                    throw ValidationException::withMessages([
                        'status' => 'Order yang sudah dibatalkan atau terkunci (label_locked) tidak dapat diubah statusnya.',
                    ]);
                }

                if ($oldStatus === 'pesanan_selesai') {
                    throw ValidationException::withMessages([
                        'status' => 'Order yang sudah Pesanan Selesai terkunci. Hubungi Admin untuk koreksi.',
                    ]);
                }

                if ($newStatus === 'sedang_dikirim') {
                    throw ValidationException::withMessages([
                        'status' => 'Status Sedang Dikirim hanya diisi otomatis saat gudang menandai Diterima Kurir.',
                    ]);
                }

                if ($newStatus === 'dibatalkan' && $order->status_gudang !== 'menunggu_packing') {
                    throw ValidationException::withMessages([
                        'status' => 'Order yang sudah Proses Packing atau Diterima Kurir tidak bisa dibatalkan oleh CS.',
                    ]);
                }
            }

            // Jika dibatalkan, lepaskan reservasi stok (jika masih menunggu_packing/proses_packing)
            if ($newStatus === 'dibatalkan' && $order->status_gudang !== 'diterima_kurir') {
                $productIds = $order->items->pluck('product_id')->sort()->values();
                $products = Product::whereIn('id', $productIds)->lockForUpdate()->get()->keyBy('id');

                foreach ($order->items as $item) {
                    $product = $products[$item->product_id] ?? null;
                    if ($product) {
                        $releaseQty = min($product->stock_reserved, $item->qty);
                        if ($releaseQty > 0) {
                            $product->decrement('stock_reserved', $releaseQty);
                            StockMovement::create([
                                'product_id' => $product->id,
                                'type' => 'released',
                                'qty' => $releaseQty,
                                'balance_physical_after' => $product->stock_physical,
                                'balance_reserved_after' => $product->fresh()->stock_reserved,
                                'reference_type' => Order::class,
                                'reference_id' => $order->id,
                                'user_id' => $user->id,
                                'reason' => $reason ?: 'Order dibatalkan',
                            ]);
                        }
                    }
                }
            }

            $source = $isLimitedFallbackArrange
                ? 'manual_fallback_arrange'
                : (($syncMode === 'api_active' && $user->role === 'admin') ? 'admin_override' : 'manual_input');

            $updatePayload = [
                'status_pesanan' => $newStatus,
                'marketplace_status_changed_at' => now(),
                'last_updated_source' => $source,
                'last_source_updated_at' => now(),
            ];
            if ($newStatus === 'dibatalkan' && \Illuminate\Support\Facades\Schema::hasColumn('orders', 'label_locked')) {
                $updatePayload['label_locked'] = true;
            }
            $order->forceFill($updatePayload)->save();

            OrderStatusLog::create([
                'order_id' => $order->id,
                'track' => 'marketplace',
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'user_id' => $user->id,
                'reason' => $reason,
            ]);

            $auditAction = 'ubah_status_order';
            $auditReason = $reason;
            if ($isLimitedFallbackArrange) {
                $lock = Cache::lock("warehouse_enqueue:{$order->store_id}:{$order->no_pesanan}", 10);
                $lock->get();
                try {
                    if ($order->status_gudang === 'archived') {
                        $order->status_gudang = 'menunggu_packing';
                        $order->warehouse_status_changed_at = now();
                        $order->save();
                    }
                } finally {
                    $lock->release();
                }

                app(AuditLogService::class)->log(
                    action: 'order.manual_fallback_arrange',
                    tableName: 'orders',
                    recordId: $order->id,
                    oldValues: ['status_pesanan' => $oldStatus],
                    newValues: ['status_pesanan' => $newStatus, 'source' => 'manual_fallback_arrange'],
                    reason: $reason ?: 'Transisi terbatas Perlu Diproses -> Sedang Diproses (toggle Atur Pengiriman OFF)',
                    userId: $user->id,
                );
            } elseif ($syncMode === 'api_active' && $user->role === 'admin') {
                $auditAction = 'admin_override_order_status';
            } elseif ($syncMode === 'hybrid_fallback') {
                $auditAction = 'hybrid_fallback_manual_status_update';
                $auditReason = $reason ?: 'Fallback manual status update pada mode Hybrid Fallback';
            }

            $this->auditLogService->log(
                $auditAction,
                'orders',
                $order->id,
                ['status_pesanan' => $oldStatus],
                ['status_pesanan' => $newStatus],
                $auditReason,
                $user->id
            );

            return $order->fresh();
        });
        } catch (ValidationException $e) {
            if (isset($e->errors()['status'][0])) {
                $this->auditLogService->log(
                    'order.status_update_rejected',
                    'orders',
                    $order->id,
                    ['status_pesanan' => $order->status_pesanan, 'label_locked' => (bool) $order->label_locked],
                    ['status_pesanan' => $newStatus],
                    $e->errors()['status'][0],
                    $user->id
                );
            }
            throw $e;
        }

        app(CacheInvalidationService::class)->invalidateOrders();

        return $updated;
    }

    /**
     * Tandai order sebagai Retur (Layar 28 - Retur Sederhana CS).
     */
    public function markReturn(Order $order, array $data, User $user): Order
    {
        $updated = DB::transaction(function () use ($order, $data, $user) {
            $order = Order::with('orderReturn')->lockForUpdate()->findOrFail($order->id);

            if ($order->status_pesanan === 'dibatalkan') {
                throw ValidationException::withMessages([
                    'status' => 'Order yang sudah dibatalkan tidak dapat ditandai retur.',
                ]);
            }

            if ($user->role !== 'admin' && $order->status_pesanan === 'pesanan_selesai') {
                throw ValidationException::withMessages([
                    'status' => 'Order yang sudah Pesanan Selesai terkunci. Hubungi Admin untuk membuka kunci.',
                ]);
            }

            $oldStatus = $order->status_pesanan;
            $shippingBearer = $data['shipping_bearer'];
            $shippingCost = $shippingBearer === 'seller' && isset($data['return_shipping_cost']) && $data['return_shipping_cost'] !== ''
                ? (float) $data['return_shipping_cost']
                : null;
            $isShippingMissing = $shippingBearer === 'seller' && $shippingCost === null;

            $packingLoss = (float) $order->packing_fee_snapshot;
            $shippingLoss = $shippingBearer === 'seller' ? ($shippingCost ?? 0.0) : 0.0;
            $returnLossTotal = $packingLoss + $shippingLoss;

            OrderReturn::updateOrCreate(
                ['order_id' => $order->id],
                [
                    'reason' => $data['reason'],
                    'has_marketplace_tag' => (bool) ($data['has_marketplace_tag'] ?? false),
                    'shipping_bearer' => $shippingBearer,
                    'return_shipping_cost' => $shippingCost,
                    'is_shipping_cost_missing' => $isShippingMissing,
                    'condition' => $order->orderReturn?->condition ?? 'pending',
                    'packing_loss' => $packingLoss,
                    'shipping_loss' => $shippingLoss,
                    'hpp_loss' => $order->orderReturn?->hpp_loss ?? 0,
                ]
            );

            $order->update([
                'status_pesanan' => 'retur',
                'marketplace_status_changed_at' => now(),
                'return_loss_total' => $returnLossTotal + (float) ($order->orderReturn?->hpp_loss ?? 0),
                'net_profit' => -($returnLossTotal + (float) ($order->orderReturn?->hpp_loss ?? 0) + (float) $order->ad_cost_allocated),
                'margin_pct' => 0,
            ]);

            if ($oldStatus !== 'retur') {
                OrderStatusLog::create([
                    'order_id' => $order->id,
                    'track' => 'marketplace',
                    'old_status' => $oldStatus,
                    'new_status' => 'retur',
                    'user_id' => $user->id,
                    'reason' => $data['reason'],
                ]);
            }

            $this->auditLogService->log(
                'tandai_retur',
                'orders',
                $order->id,
                ['status_pesanan' => $oldStatus],
                [
                    'status_pesanan' => 'retur',
                    'shipping_bearer' => $shippingBearer,
                    'return_shipping_cost' => $shippingCost,
                ],
                $data['reason'],
                $user->id
            );

            return $order->fresh(['orderReturn']);
        });

        app(CacheInvalidationService::class)->invalidateOrders();

        return $updated;
    }
}
