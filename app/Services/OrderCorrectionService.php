<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderStatusLog;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderCorrectionService
{
    public function __construct(
        private AuditLogService $auditLogService
    ) {}

    public function apply(Order $order, array $data, User $admin): Order
    {
        return DB::transaction(function () use ($order, $data, $admin) {
            $order = Order::with(['items', 'orderReturn'])->lockForUpdate()->findOrFail($order->id);
            $type = $data['correction_type'];
            $reason = $data['reason'];

            $oldValues = [];
            $newValues = [];

            if ($type === 'unlock_completed') {
                $oldStatus = $order->status_pesanan;
                $targetStatus = $data['new_status'] ?? 'sedang_dikirim';

                $oldValues = ['status_pesanan' => $oldStatus];
                $newValues = ['status_pesanan' => $targetStatus];

                $order->update([
                    'status_pesanan' => $targetStatus,
                    'marketplace_status_changed_at' => now(),
                ]);

                OrderStatusLog::create([
                    'order_id' => $order->id,
                    'track' => 'marketplace',
                    'old_status' => $oldStatus,
                    'new_status' => $targetStatus,
                    'user_id' => $admin->id,
                    'reason' => $reason,
                ]);
            } elseif ($type === 'fix_shipping_status') {
                $oldStatus = $order->status_pesanan;
                $targetStatus = $data['new_status'] ?? 'sedang_dikirim';

                $oldValues = ['status_pesanan' => $oldStatus];
                $newValues = ['status_pesanan' => $targetStatus];

                $order->update([
                    'status_pesanan' => $targetStatus,
                    'marketplace_status_changed_at' => now(),
                ]);

                OrderStatusLog::create([
                    'order_id' => $order->id,
                    'track' => 'marketplace',
                    'old_status' => $oldStatus,
                    'new_status' => $targetStatus,
                    'user_id' => $admin->id,
                    'reason' => $reason,
                ]);
            } elseif ($type === 'edit_items') {
                $newItems = $data['items'] ?? [];
                if (empty($newItems)) {
                    throw ValidationException::withMessages([
                        'items' => 'Daftar item tidak boleh kosong.',
                    ]);
                }

                $oldValues = [
                    'total_jual' => (float) $order->total_jual,
                    'total_hpp' => (float) $order->total_hpp,
                ];

                $oldItemsByProduct = $order->items->keyBy('product_id');
                $allProductIds = collect($newItems)->pluck('product_id')
                    ->merge($order->items->pluck('product_id'))
                    ->unique()
                    ->sort()
                    ->values();

                $products = Product::whereIn('id', $allProductIds)->lockForUpdate()->get()->keyBy('id');

                // Kembalikan stok lama sesuai status gudang
                foreach ($order->items as $oldItem) {
                    $product = $products[$oldItem->product_id] ?? null;
                    if ($product) {
                        if ($order->status_gudang === 'diterima_kurir') {
                            $product->increment('stock_physical', $oldItem->qty);
                        } else {
                            $release = min($product->stock_reserved, $oldItem->qty);
                            if ($release > 0) {
                                $product->decrement('stock_reserved', $release);
                            }
                        }
                    }
                }

                $order->items()->delete();

                $totalJual = 0;
                $totalHpp = 0;

                foreach ($newItems as $itemData) {
                    $product = $products[$itemData['product_id']];
                    $qty = (int) $itemData['qty'];
                    $price = (float) $itemData['selling_price_per_pcs'];
                    // HPP item lama tetap snapshot; item baru memakai HPP aktif saat koreksi
                    $hppSnapshot = $oldItemsByProduct->has($product->id)
                        ? (float) $oldItemsByProduct->get($product->id)->hpp_snapshot
                        : (float) $product->hpp;

                    if ($order->status_gudang === 'diterima_kurir') {
                        if ($product->stock_physical < $qty) {
                            throw ValidationException::withMessages([
                                'items' => "Stok fisik {$product->sku} tidak mencukupi.",
                            ]);
                        }
                        $product->decrement('stock_physical', $qty);
                        StockMovement::create([
                            'product_id' => $product->id,
                            'type' => 'adjustment',
                            'qty' => -$qty,
                            'balance_physical_after' => $product->stock_physical,
                            'reference_type' => Order::class,
                            'reference_id' => $order->id,
                            'user_id' => $admin->id,
                            'reason' => "Koreksi order: {$reason}",
                        ]);
                    } else {
                        $available = $product->stock_physical - $product->stock_reserved;
                        if ($available < $qty) {
                            throw ValidationException::withMessages([
                                'items' => "Stok tersedia {$product->sku} tidak mencukupi.",
                            ]);
                        }
                        $product->increment('stock_reserved', $qty);
                    }

                    $subtotal = $qty * $price;
                    $totalJual += $subtotal;
                    $totalHpp += ($qty * $hppSnapshot);

                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'qty' => $qty,
                        'harga_jual_per_pcs' => $price,
                        'hpp_snapshot' => $hppSnapshot,
                        'subtotal' => $subtotal,
                    ]);
                }

                $platformFee = round($totalJual * ((float) $order->platform_fee_pct_snapshot / 100), 2);
                $netProfit = $totalJual - $totalHpp - $platformFee - (float) $order->marketplace_fixed_fee_snapshot - (float) $order->packing_fee_snapshot - (float) $order->ad_cost_allocated - (float) $order->return_loss_total;
                $marginPct = $totalJual > 0 ? round(($netProfit / $totalJual) * 100, 2) : 0;

                $order->update([
                    'total_jual' => $totalJual,
                    'total_hpp' => $totalHpp,
                    'platform_fee_amount' => $platformFee,
                    'net_profit' => $netProfit,
                    'margin_pct' => $marginPct,
                ]);

                $newValues = [
                    'total_jual' => $totalJual,
                    'total_hpp' => $totalHpp,
                ];
            } elseif ($type === 'fix_return_shipping') {
                $bearer = $data['shipping_bearer'] ?? 'seller';
                $cost = $bearer === 'seller' && isset($data['return_shipping_cost']) && $data['return_shipping_cost'] !== ''
                    ? (float) $data['return_shipping_cost']
                    : null;

                $oldValues = [
                    'shipping_bearer' => $order->orderReturn?->shipping_bearer,
                    'return_shipping_cost' => $order->orderReturn?->return_shipping_cost,
                ];
                $newValues = [
                    'shipping_bearer' => $bearer,
                    'return_shipping_cost' => $cost,
                ];

                $packingLoss = (float) $order->packing_fee_snapshot;
                $shippingLoss = $bearer === 'seller' ? ($cost ?? 0.0) : 0.0;
                $hppLoss = (float) ($order->orderReturn?->hpp_loss ?? 0);
                $returnLossTotal = $packingLoss + $shippingLoss + $hppLoss;

                OrderReturn::updateOrCreate(
                    ['order_id' => $order->id],
                    [
                        'reason' => $order->orderReturn?->reason ?? $reason,
                        'shipping_bearer' => $bearer,
                        'return_shipping_cost' => $cost,
                        'is_shipping_cost_missing' => $bearer === 'seller' && $cost === null,
                        'packing_loss' => $packingLoss,
                        'shipping_loss' => $shippingLoss,
                    ]
                );

                $order->update([
                    'return_loss_total' => $returnLossTotal,
                    'net_profit' => -($returnLossTotal + (float) $order->ad_cost_allocated),
                ]);
            }

            $this->auditLogService->log(
                'koreksi_order',
                'orders',
                $order->id,
                $oldValues,
                $newValues,
                $reason,
                $admin->id
            );

            return $order->fresh();
        });
    }
}
