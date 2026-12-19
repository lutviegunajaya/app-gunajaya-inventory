<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\OrderReturnItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Http\UploadedFile;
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

    /**
     * Simpan draf pemeriksaan retur lengkap (Layar 38) tanpa memotong/mengembalikan stok.
     */
    public function saveDraft(OrderReturn $orderReturn, array $data, array $uploadedFiles, User $user): OrderReturn
    {
        return DB::transaction(function () use ($orderReturn, $data, $uploadedFiles, $user) {
            $orderReturn = OrderReturn::lockForUpdate()->findOrFail($orderReturn->id);

            if ($orderReturn->condition !== 'pending') {
                throw ValidationException::withMessages([
                    'condition' => 'Retur yang sudah dikonfirmasi tidak dapat disimpan sebagai draf.',
                ]);
            }

            $evidencePaths = $this->mergeEvidencePaths($data['existing_evidences'] ?? [], $uploadedFiles);

            $orderReturn->update([
                'evidence_paths' => $evidencePaths,
                'notes' => $data['notes'] ?? null,
                'draft_data' => [
                    'decision' => $data['decision'],
                    'items' => $data['items'],
                    'saved_by' => $user->id,
                    'saved_at' => now()->toIso8601String(),
                ],
            ]);

            return $orderReturn->fresh();
        });
    }

    /**
     * Konfirmasi pemeriksaan retur lengkap per item dengan bukti foto/video (Layar 38).
     */
    public function confirmInspection(OrderReturn $orderReturn, array $data, array $uploadedFiles, User $user): OrderReturn
    {
        return DB::transaction(function () use ($orderReturn, $data, $uploadedFiles, $user) {
            $orderReturn = OrderReturn::lockForUpdate()->findOrFail($orderReturn->id);
            $order = Order::with('items')->lockForUpdate()->findOrFail($orderReturn->order_id);

            if ($orderReturn->condition !== 'pending') {
                throw ValidationException::withMessages([
                    'condition' => 'Kondisi retur untuk order ini sudah dikonfirmasi sebelumnya.',
                ]);
            }

            $decision = $data['decision'];
            $evidencePaths = $this->mergeEvidencePaths($data['existing_evidences'] ?? [], $uploadedFiles);
            $itemsInput = collect($data['items'])->keyBy('order_item_id');

            $hasUnsellable = false;
            foreach ($order->items as $orderItem) {
                $input = $itemsInput->get($orderItem->id);
                if (! $input) {
                    throw ValidationException::withMessages([
                        'items' => "Item order #{$orderItem->id} wajib disertakan dalam pemeriksaan.",
                    ]);
                }

                $qtyReturned = (int) $input['qty_returned'];
                if ($qtyReturned > $orderItem->qty) {
                    throw ValidationException::withMessages([
                        'items' => 'Qty kembali tidak boleh melebihi qty order.',
                    ]);
                }

                $itemCondition = $decision === 'sellable'
                    ? 'sellable'
                    : ($decision === 'unsellable' || $decision === 'lost' ? 'unsellable' : $input['condition']);

                if ($itemCondition === 'unsellable' && $decision !== 'lost') {
                    $hasUnsellable = true;
                }
            }

            if (($hasUnsellable || in_array($decision, ['partial', 'unsellable'], true)) && empty($evidencePaths)) {
                throw ValidationException::withMessages([
                    'evidences' => 'Bukti foto/video wajib diunggah untuk barang tidak layak jual.',
                ]);
            }

            $productIds = $order->items->pluck('product_id')->sort()->values();
            $products = Product::whereIn('id', $productIds)->lockForUpdate()->get()->keyBy('id');

            $totalHppLoss = 0.0;
            $sellableCount = 0;
            $unsellableCount = 0;

            foreach ($order->items as $orderItem) {
                $input = $itemsInput->get($orderItem->id);
                $qtyReturned = $decision === 'lost'
                    ? 0
                    : ($decision === 'sellable' ? $orderItem->qty : (int) $input['qty_returned']);

                $itemCondition = $decision === 'sellable'
                    ? 'sellable'
                    : ($decision === 'unsellable' || $decision === 'lost' ? 'unsellable' : $input['condition']);

                $hppSnapshot = (float) $orderItem->hpp_snapshot;
                $itemHppLoss = 0.0;

                if ($decision === 'lost' || $itemCondition === 'unsellable') {
                    $itemHppLoss = $hppSnapshot * $orderItem->qty;
                    $unsellableCount++;
                } else {
                    $sellableCount++;
                    if ($qtyReturned > 0) {
                        $product = $products[$orderItem->product_id] ?? null;
                        if ($product) {
                            $product->increment('stock_physical', $qtyReturned);
                            StockMovement::create([
                                'product_id' => $product->id,
                                'type' => 'return_in',
                                'qty' => $qtyReturned,
                                'balance_physical_after' => $product->fresh()->stock_physical,
                                'balance_reserved_after' => $product->stock_reserved,
                                'reference_type' => Order::class,
                                'reference_id' => $order->id,
                                'user_id' => $user->id,
                                'reason' => "Retur masuk layak jual ({$order->no_pesanan})",
                            ]);
                        }
                    }
                    $missingQty = max(0, $orderItem->qty - $qtyReturned);
                    if ($missingQty > 0) {
                        $itemHppLoss = $hppSnapshot * $missingQty;
                    }
                }

                $totalHppLoss += $itemHppLoss;

                OrderReturnItem::updateOrCreate(
                    [
                        'return_id' => $orderReturn->id,
                        'order_item_id' => $orderItem->id,
                    ],
                    [
                        'product_id' => $orderItem->product_id,
                        'qty_order' => $orderItem->qty,
                        'qty_returned' => $qtyReturned,
                        'condition' => $itemCondition,
                        'hpp_snapshot' => $hppSnapshot,
                        'hpp_loss' => $itemHppLoss,
                    ]
                );
            }

            $finalCondition = $decision === 'lost'
                ? 'lost'
                : ($sellableCount > 0 && $unsellableCount > 0
                    ? 'partial'
                    : ($sellableCount > 0 ? 'sellable' : 'unsellable'));

            $packingLoss = (float) $order->packing_fee_snapshot;
            $shippingLoss = (float) $orderReturn->shipping_loss;
            $returnLossTotal = $totalHppLoss + $packingLoss + $shippingLoss;

            $oldCondition = $orderReturn->condition;
            $orderReturn->update([
                'condition' => $finalCondition,
                'hpp_loss' => $totalHppLoss,
                'packing_loss' => $packingLoss,
                'evidence_paths' => $evidencePaths,
                'notes' => $data['notes'] ?? null,
                'draft_data' => null,
                'confirmed_by' => $user->id,
                'confirmed_at' => now(),
            ]);

            $order->update([
                'return_loss_total' => $returnLossTotal,
                'net_profit' => -($returnLossTotal + (float) $order->ad_cost_allocated),
                'margin_pct' => 0,
            ]);

            $this->auditLogService->log(
                'konfirmasi_retur_lengkap',
                'returns',
                $orderReturn->id,
                ['condition' => $oldCondition],
                [
                    'condition' => $finalCondition,
                    'decision' => $decision,
                    'hpp_loss' => $totalHppLoss,
                    'return_loss_total' => $returnLossTotal,
                    'evidence_count' => count($evidencePaths),
                ],
                "Konfirmasi pemeriksaan retur lengkap: {$finalCondition}",
                $user->id
            );

            return $orderReturn->fresh(['items', 'order']);
        });
    }

    private function mergeEvidencePaths(array $existing, array $uploadedFiles): array
    {
        $paths = array_values(array_filter($existing, fn ($p) => is_string($p) && $p !== ''));
        foreach ($uploadedFiles as $file) {
            if ($file instanceof UploadedFile) {
                $paths[] = $file->store('return-evidences', 'public');
            }
        }

        return array_values(array_unique($paths));
    }
}
