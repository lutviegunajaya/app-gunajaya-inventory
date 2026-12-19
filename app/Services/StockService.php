<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\HppHistory;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockService
{
    public function __construct(
        protected AuditLogService $auditLogService,
    ) {}

    /**
     * Reserve stock for an order (Menunggu Packing): increases stock_reserved.
     *
     * @param  array<int, array{product_id: int, qty: int}>  $items
     */
    public function reserveStock(
        array $items,
        ?string $referenceType,
        ?int $referenceId,
        int $userId,
        string $reason = 'Reservasi stok order',
    ): void {
        if (empty($items)) {
            return;
        }

        DB::transaction(function () use ($items, $referenceType, $referenceId, $userId, $reason) {
            $grouped = $this->groupItemsByProduct($items);
            $productIds = array_keys($grouped);
            sort($productIds);

            $products = Product::query()
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($productIds as $productId) {
                $qty = $grouped[$productId];
                if ($qty <= 0) {
                    throw new InvalidArgumentException('Jumlah reservasi stok harus lebih dari 0.');
                }

                /** @var Product|null $product */
                $product = $products->get($productId);
                if (! $product) {
                    throw new InvalidArgumentException("Produk ID {$productId} tidak ditemukan.");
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

                $product->stock_reserved += $qty;
                $product->save();

                StockMovement::create([
                    'product_id' => $product->id,
                    'type' => 'reserved',
                    'qty' => $qty,
                    'balance_physical_after' => $product->stock_physical,
                    'balance_reserved_after' => $product->stock_reserved,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'user_id' => $userId,
                    'reason' => $reason,
                    'created_at' => now(),
                ]);
            }
        });
    }

    /**
     * Release previously reserved stock (e.g., order cancelled before handover).
     *
     * @param  array<int, array{product_id: int, qty: int}>  $items
     */
    public function releaseStock(
        array $items,
        ?string $referenceType,
        ?int $referenceId,
        int $userId,
        string $reason = 'Pembatalan order',
    ): void {
        if (empty($items)) {
            return;
        }

        DB::transaction(function () use ($items, $referenceType, $referenceId, $userId, $reason) {
            $grouped = $this->groupItemsByProduct($items);
            $productIds = array_keys($grouped);
            sort($productIds);

            $products = Product::query()
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($productIds as $productId) {
                $qty = $grouped[$productId];
                if ($qty <= 0) {
                    continue;
                }

                /** @var Product|null $product */
                $product = $products->get($productId);
                if (! $product) {
                    continue;
                }

                $releaseQty = min($qty, $product->stock_reserved);
                $product->stock_reserved = max(0, $product->stock_reserved - $releaseQty);
                $product->save();

                StockMovement::create([
                    'product_id' => $product->id,
                    'type' => 'released',
                    'qty' => -$releaseQty,
                    'balance_physical_after' => $product->stock_physical,
                    'balance_reserved_after' => $product->stock_reserved,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'user_id' => $userId,
                    'reason' => $reason,
                    'created_at' => now(),
                ]);
            }
        });
    }

    /**
     * Deduct physical and reserved stock upon courier handover (Diterima Kurir).
     *
     * @param  array<int, array{product_id: int, qty: int}>  $items
     */
    public function deductPhysicalStock(
        array $items,
        ?string $referenceType,
        ?int $referenceId,
        int $userId,
        string $reason = 'Serah terima kurir',
    ): void {
        if (empty($items)) {
            return;
        }

        DB::transaction(function () use ($items, $referenceType, $referenceId, $userId, $reason) {
            $grouped = $this->groupItemsByProduct($items);
            $productIds = array_keys($grouped);
            sort($productIds);

            $products = Product::query()
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($productIds as $productId) {
                $qty = $grouped[$productId];
                if ($qty <= 0) {
                    continue;
                }

                /** @var Product|null $product */
                $product = $products->get($productId);
                if (! $product) {
                    throw new InvalidArgumentException("Produk ID {$productId} tidak ditemukan.");
                }

                if ($product->stock_physical < $qty) {
                    throw new InsufficientStockException(
                        $product->sku,
                        $product->stock_physical,
                        $qty,
                        "Stok fisik untuk SKU {$product->sku} tidak mencukupi untuk serah terima."
                    );
                }

                $product->stock_physical -= $qty;
                $product->stock_reserved = max(0, $product->stock_reserved - $qty);
                $product->save();

                StockMovement::create([
                    'product_id' => $product->id,
                    'type' => 'out',
                    'qty' => -$qty,
                    'balance_physical_after' => $product->stock_physical,
                    'balance_reserved_after' => $product->stock_reserved,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'user_id' => $userId,
                    'reason' => $reason,
                    'created_at' => now(),
                ]);
            }
        });
    }

    /**
     * Record incoming goods (Barang Masuk) and create a pending HPP suggestion if price differs (PRD 4.1).
     */
    public function recordGoodsReceipt(
        Product $product,
        int $qty,
        float $buyHppPerPcs,
        string $referenceNote,
        ?string $supplier,
        int $userId,
    ): StockMovement {
        if ($qty <= 0) {
            throw new InvalidArgumentException('Jumlah barang masuk harus lebih dari 0.');
        }

        return DB::transaction(function () use ($product, $qty, $buyHppPerPcs, $referenceNote, $supplier, $userId) {
            /** @var Product $locked */
            $locked = Product::query()->where('id', $product->id)->lockForUpdate()->firstOrFail();

            $locked->stock_physical += $qty;
            $locked->save();

            $movement = StockMovement::create([
                'product_id' => $locked->id,
                'type' => 'in',
                'qty' => $qty,
                'balance_physical_after' => $locked->stock_physical,
                'balance_reserved_after' => $locked->stock_reserved,
                'reference_type' => 'goods_receipt',
                'reference_id' => null,
                'user_id' => $userId,
                'reason' => "Barang masuk nota {$referenceNote}".($supplier ? " · {$supplier}" : ''),
                'created_at' => now(),
            ]);

            if (round($buyHppPerPcs, 2) !== round((float) $locked->hpp, 2)) {
                HppHistory::create([
                    'product_id' => $locked->id,
                    'old_hpp' => (float) $locked->hpp,
                    'new_hpp' => round($buyHppPerPcs, 2),
                    'source' => 'goods_receipt',
                    'reference_note' => $referenceNote,
                    'supplier' => $supplier,
                    'status' => 'pending',
                    'recorded_by' => $userId,
                ]);
            }

            return $movement;
        });
    }

    /**
     * @param  array<int, array{product_id: int, qty: int}>  $items
     * @return array<int, int>
     */
    protected function groupItemsByProduct(array $items): array
    {
        $grouped = [];
        foreach ($items as $item) {
            $id = (int) $item['product_id'];
            $grouped[$id] = ($grouped[$id] ?? 0) + (int) $item['qty'];
        }

        return $grouped;
    }
}
