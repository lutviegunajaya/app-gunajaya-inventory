<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\HppHistory;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockOpname;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockService
{
    public function __construct(
        protected AuditLogService $auditLogService,
        protected ProductService $productService,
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
     * Kembalikan stok fisik dan stok dipesan saat admin membatalkan serah terima kurir.
     *
     * @param  array<int, array{product_id: int, qty: int}>  $items
     */
    public function restoreHandoverStock(
        array $items,
        ?string $referenceType,
        ?int $referenceId,
        int $userId,
        string $reason = 'Pembatalan serah terima kurir',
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

                $product->stock_physical += $qty;
                $product->stock_reserved += $qty;
                $product->save();

                StockMovement::create([
                    'product_id' => $product->id,
                    'type' => 'in',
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
     * Record batch incoming goods (Layar 37: Barang Masuk multi-item).
     * Never auto-updates active HPP; creates pending HPP suggestions for Admin (PRD 4.1).
     *
     * @param  array<int, array{product_id: int, qty: int, buy_hpp_per_pcs: float}>  $items
     * @return array{movements_count: int, suggestions_count: int, total_qty: int, total_value: float}
     */
    public function recordGoodsReceiptBatch(
        array $items,
        string $referenceNote,
        ?string $supplier,
        string $receiptDate,
        int $userId,
    ): array {
        if (empty($items)) {
            throw new InvalidArgumentException('Minimal satu baris produk wajib diisi.');
        }

        return DB::transaction(function () use ($items, $referenceNote, $supplier, $receiptDate, $userId) {
            $productIds = collect($items)->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();

            $products = Product::query()
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $movementsCount = 0;
            $suggestionsCount = 0;
            $totalQty = 0;
            $totalValue = 0.0;

            foreach ($items as $item) {
                $productId = (int) $item['product_id'];
                $qty = (int) $item['qty'];
                $buyHpp = round((float) $item['buy_hpp_per_pcs'], 2);

                if ($qty <= 0) {
                    throw new InvalidArgumentException('Qty barang masuk wajib lebih dari 0.');
                }

                if ($buyHpp < 0) {
                    throw new InvalidArgumentException('Harga beli per pcs tidak boleh negatif.');
                }

                /** @var Product|null $locked */
                $locked = $products->get($productId);
                if (! $locked) {
                    throw new InvalidArgumentException("Produk ID {$productId} tidak ditemukan.");
                }

                $oldPhysical = $locked->stock_physical;
                $locked->stock_physical += $qty;
                $locked->save();

                StockMovement::create([
                    'product_id' => $locked->id,
                    'type' => 'in',
                    'qty' => $qty,
                    'balance_physical_after' => $locked->stock_physical,
                    'balance_reserved_after' => $locked->stock_reserved,
                    'reference_type' => 'goods_receipt',
                    'reference_id' => null,
                    'user_id' => $userId,
                    'reason' => "Barang masuk nota {$referenceNote} ({$receiptDate})".($supplier ? " · {$supplier}" : ''),
                    'created_at' => now(),
                ]);

                if ($buyHpp !== round((float) $locked->hpp, 2)) {
                    HppHistory::create([
                        'product_id' => $locked->id,
                        'old_hpp' => (float) $locked->hpp,
                        'new_hpp' => $buyHpp,
                        'source' => 'goods_receipt',
                        'reference_note' => $referenceNote,
                        'supplier' => $supplier,
                        'status' => 'pending',
                        'recorded_by' => $userId,
                    ]);
                    $suggestionsCount++;
                }

                $this->auditLogService->log(
                    action: 'goods_receipt',
                    tableName: 'products',
                    recordId: $locked->id,
                    oldValues: ['stock_physical' => $oldPhysical],
                    newValues: [
                        'stock_physical' => $locked->stock_physical,
                        'qty_in' => $qty,
                        'buy_hpp_per_pcs' => $buyHpp,
                        'reference_note' => $referenceNote,
                        'supplier' => $supplier,
                    ],
                    reason: "Barang masuk nota {$referenceNote}",
                    userId: $userId,
                );

                $movementsCount++;
                $totalQty += $qty;
                $totalValue += $qty * $buyHpp;
            }

            return [
                'movements_count' => $movementsCount,
                'suggestions_count' => $suggestionsCount,
                'total_qty' => $totalQty,
                'total_value' => $totalValue,
            ];
        });
    }

    /**
     * Adjust physical stock (Layar 33: Rusak, Hilang, atau Koreksi Tambah).
     */
    public function adjustStock(
        Product $product,
        string $adjustmentType,
        int $qty,
        string $reason,
        int $userId,
    ): StockMovement {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new InvalidArgumentException('Alasan penyesuaian stok wajib diisi.');
        }

        if ($qty <= 0) {
            throw new InvalidArgumentException('Qty penyesuaian wajib lebih dari 0.');
        }

        $typeLabels = [
            'damaged' => 'Rusak',
            'lost' => 'Hilang',
            'correction_add' => 'Koreksi tambah',
        ];

        if (! array_key_exists($adjustmentType, $typeLabels)) {
            throw new InvalidArgumentException('Jenis penyesuaian stok tidak valid.');
        }

        return DB::transaction(function () use ($product, $adjustmentType, $qty, $trimmedReason, $userId, $typeLabels) {
            /** @var Product $locked */
            $locked = Product::query()->where('id', $product->id)->lockForUpdate()->firstOrFail();
            $oldPhysical = $locked->stock_physical;
            $available = $locked->stock_physical - $locked->stock_reserved;

            if (in_array($adjustmentType, ['damaged', 'lost'], true)) {
                if ($available < $qty) {
                    throw new InsufficientStockException(
                        $locked->sku,
                        max(0, $available),
                        $qty,
                        "Stok tersedia {$locked->sku} hanya {$available} pcs. Penyesuaian tidak boleh membuat stok tersedia negatif atau kurang dari stok dipesan ({$locked->stock_reserved} pcs)."
                    );
                }

                $delta = -$qty;
                $locked->stock_physical -= $qty;
            } else {
                $delta = $qty;
                $locked->stock_physical += $qty;
            }

            $locked->save();

            $movement = StockMovement::create([
                'product_id' => $locked->id,
                'type' => 'adjustment',
                'qty' => $delta,
                'balance_physical_after' => $locked->stock_physical,
                'balance_reserved_after' => $locked->stock_reserved,
                'reference_type' => 'stock_adjustment',
                'reference_id' => null,
                'user_id' => $userId,
                'reason' => "{$typeLabels[$adjustmentType]} · {$trimmedReason}",
                'created_at' => now(),
            ]);

            $this->auditLogService->log(
                action: 'stock_adjustment',
                tableName: 'products',
                recordId: $locked->id,
                oldValues: ['stock_physical' => $oldPhysical],
                newValues: [
                    'stock_physical' => $locked->stock_physical,
                    'adjustment_type' => $adjustmentType,
                    'qty_delta' => $delta,
                ],
                reason: "{$typeLabels[$adjustmentType]}: {$trimmedReason}",
                userId: $userId,
            );

            return $movement;
        });
    }

    /**
     * Move product rack location (Layar 33: Pindah Rak).
     */
    public function moveRack(
        Product $product,
        string $targetLocationCode,
        ?int $qtyMoved,
        ?string $reason,
        int $userId,
    ): StockMovement {
        $normalizedTarget = strtoupper(trim($targetLocationCode));
        if ($normalizedTarget === '') {
            throw new InvalidArgumentException('Rak tujuan wajib diisi.');
        }

        return DB::transaction(function () use ($product, $normalizedTarget, $qtyMoved, $reason, $userId) {
            /** @var Product $locked */
            $locked = Product::query()->with('location')->where('id', $product->id)->lockForUpdate()->firstOrFail();

            $oldLocationId = $locked->location_id;
            $oldLocationCode = $locked->location?->code ?? '-';
            $newLocationId = $this->productService->resolveLocationId($normalizedTarget);

            if ($newLocationId === $oldLocationId) {
                throw new InvalidArgumentException("Produk {$locked->sku} sudah berada di rak {$normalizedTarget}.");
            }

            $locked->location_id = $newLocationId;
            $locked->save();

            $movedCount = ($qtyMoved !== null && $qtyMoved > 0)
                ? min($qtyMoved, max(1, $locked->stock_physical))
                : $locked->stock_physical;

            $reasonText = "{$oldLocationCode} ke {$normalizedTarget}"
                .($reason && trim($reason) !== '' ? ' · '.trim($reason) : '');

            $movement = StockMovement::create([
                'product_id' => $locked->id,
                'type' => 'rack_move',
                'qty' => $movedCount,
                'balance_physical_after' => $locked->stock_physical,
                'balance_reserved_after' => $locked->stock_reserved,
                'reference_type' => 'rack_move',
                'reference_id' => null,
                'user_id' => $userId,
                'reason' => $reasonText,
                'created_at' => now(),
            ]);

            $this->auditLogService->log(
                action: 'rack_move',
                tableName: 'products',
                recordId: $locked->id,
                oldValues: [
                    'location_id' => $oldLocationId,
                    'location_code' => $oldLocationCode,
                ],
                newValues: [
                    'location_id' => $newLocationId,
                    'location_code' => $normalizedTarget,
                    'qty_moved' => $movedCount,
                ],
                reason: $reasonText,
                userId: $userId,
            );

            return $movement;
        });
    }

    /**
     * Complete a stock opname session (Layar 11: Tab Stock Opname).
     *
     * @param  array<int, array{product_id: int, physical_qty: int, reason?: string|null}>  $items
     * @return array{total_checked: int, adjusted_count: int}
     */
    public function completeOpname(array $items, string $opnameDate, int $userId): array
    {
        if (empty($items)) {
            throw new InvalidArgumentException('Minimal satu produk harus diperiksa dalam stock opname.');
        }

        return DB::transaction(function () use ($items, $opnameDate, $userId) {
            $productIds = collect($items)->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();

            $products = Product::query()
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $totalChecked = 0;
            $adjustedCount = 0;

            foreach ($items as $item) {
                $productId = (int) $item['product_id'];
                $physicalQty = (int) $item['physical_qty'];
                $reason = isset($item['reason']) ? trim((string) $item['reason']) : null;

                if ($physicalQty < 0) {
                    throw new InvalidArgumentException('Stok fisik hasil opname tidak boleh negatif.');
                }

                /** @var Product|null $locked */
                $locked = $products->get($productId);
                if (! $locked) {
                    throw new InvalidArgumentException("Produk ID {$productId} tidak ditemukan.");
                }

                $systemQty = $locked->stock_physical;
                $diffQty = $physicalQty - $systemQty;

                if ($diffQty !== 0 && ($reason === null || $reason === '')) {
                    throw new InvalidArgumentException("Alasan wajib diisi untuk produk {$locked->sku} yang memiliki selisih stok.");
                }

                if ($physicalQty < $locked->stock_reserved) {
                    throw new InsufficientStockException(
                        $locked->sku,
                        $locked->stock_physical,
                        $locked->stock_reserved,
                        "Stok fisik {$locked->sku} ({$physicalQty}) tidak boleh lebih kecil dari stok dipesan ({$locked->stock_reserved})."
                    );
                }

                $opname = StockOpname::create([
                    'opname_date' => $opnameDate,
                    'product_id' => $locked->id,
                    'system_qty' => $systemQty,
                    'physical_qty' => $physicalQty,
                    'diff_qty' => $diffQty,
                    'reason' => $reason ?: null,
                    'status' => 'completed',
                    'user_id' => $userId,
                    'completed_at' => now(),
                ]);

                if ($diffQty !== 0) {
                    $locked->stock_physical = $physicalQty;
                    $locked->save();

                    StockMovement::create([
                        'product_id' => $locked->id,
                        'type' => 'adjustment',
                        'qty' => $diffQty,
                        'balance_physical_after' => $locked->stock_physical,
                        'balance_reserved_after' => $locked->stock_reserved,
                        'reference_type' => 'stock_opname',
                        'reference_id' => $opname->id,
                        'user_id' => $userId,
                        'reason' => "Stock opname ({$opnameDate}) · {$reason}",
                        'created_at' => now(),
                    ]);

                    $this->auditLogService->log(
                        action: 'stock_opname',
                        tableName: 'products',
                        recordId: $locked->id,
                        oldValues: ['stock_physical' => $systemQty],
                        newValues: [
                            'stock_physical' => $locked->stock_physical,
                            'diff_qty' => $diffQty,
                            'opname_id' => $opname->id,
                        ],
                        reason: "Stock opname: {$reason}",
                        userId: $userId,
                    );

                    $adjustedCount++;
                }

                $totalChecked++;
            }

            return [
                'total_checked' => $totalChecked,
                'adjusted_count' => $adjustedCount,
            ];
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
