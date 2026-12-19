<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnService
{
    public function __construct(
        private AuditLogService $auditLogService
    ) {}

    public function confirmCondition(OrderReturn $orderReturn, string $condition, User $user): OrderReturn
    {
        return DB::transaction(function () use ($orderReturn, $condition, $user) {
            $orderReturn = OrderReturn::with('order.items')->lockForUpdate()->findOrFail($orderReturn->id);
            $order = Order::with('items')->lockForUpdate()->findOrFail($orderReturn->order_id);

            if ($orderReturn->condition !== 'pending') {
                throw ValidationException::withMessages([
                    'condition' => 'Kondisi retur untuk order ini sudah dikonfirmasi sebelumnya.',
                ]);
            }

            $oldCondition = $orderReturn->condition;
            $hppLoss = 0.0;

            if ($condition === 'sellable') {
                $productIds = $order->items->pluck('product_id')->sort()->values();
                $products = Product::whereIn('id', $productIds)->lockForUpdate()->get()->keyBy('id');

                foreach ($order->items as $item) {
                    $product = $products[$item->product_id] ?? null;
                    if ($product) {
                        $product->increment('stock_physical', $item->qty);
                        StockMovement::create([
                            'product_id' => $product->id,
                            'type' => 'return_in',
                            'qty' => $item->qty,
                            'balance_physical_after' => $product->fresh()->stock_physical,
                            'balance_reserved_after' => $product->stock_reserved,
                            'reference_type' => Order::class,
                            'reference_id' => $order->id,
                            'user_id' => $user->id,
                            'reason' => "Retur masuk layak jual ({$order->no_pesanan})",
                        ]);
                    }
                }
            } else {
                // unsellable atau lost
                $hppLoss = (float) $order->total_hpp;
            }

            $packingLoss = (float) $order->packing_fee_snapshot;
            $shippingLoss = (float) $orderReturn->shipping_loss;
            $returnLossTotal = $hppLoss + $packingLoss + $shippingLoss;

            $orderReturn->update([
                'condition' => $condition,
                'hpp_loss' => $hppLoss,
                'packing_loss' => $packingLoss,
                'confirmed_by' => $user->id,
                'confirmed_at' => now(),
            ]);

            $order->update([
                'return_loss_total' => $returnLossTotal,
                'net_profit' => -($returnLossTotal + (float) $order->ad_cost_allocated),
                'margin_pct' => 0,
            ]);

            $this->auditLogService->log(
                'konfirmasi_retur_gudang',
                'returns',
                $orderReturn->id,
                ['condition' => $oldCondition],
                [
                    'condition' => $condition,
                    'hpp_loss' => $hppLoss,
                    'return_loss_total' => $returnLossTotal,
                ],
                "Konfirmasi kondisi retur: {$condition}",
                $user->id
            );

            return $orderReturn->fresh();
        });
    }
}
