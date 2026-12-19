<?php

namespace App\Services;

use App\Models\HppHistory;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductPriceTier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class ProductService
{
    public function __construct(
        protected PricingService $pricingService,
        protected AuditLogService $auditLogService,
    ) {}

    /**
     * Create a new product, record initial HPP history, sync wholesale tiers, and log audit.
     *
     * @param  array<string, mixed>  $data
     */
    public function createProduct(array $data, int $userId, ?UploadedFile $photo = null): Product
    {
        return DB::transaction(function () use ($data, $userId, $photo) {
            $locationId = $this->resolveLocationId($data['location_code'] ?? null);
            $photoPath = $photo ? $photo->store('products', 'public') : null;
            $hpp = round((float) ($data['hpp'] ?? 0), 2);

            $product = Product::create([
                'sku' => strtoupper(trim((string) $data['sku'])),
                'name' => trim((string) $data['name']),
                'category' => isset($data['category']) && trim((string) $data['category']) !== ''
                    ? trim((string) $data['category'])
                    : null,
                'barcode' => isset($data['barcode']) && trim((string) $data['barcode']) !== ''
                    ? trim((string) $data['barcode'])
                    : null,
                'photo_path' => $photoPath,
                'hpp' => $hpp,
                'stock_physical' => max(0, (int) ($data['stock_physical'] ?? 0)),
                'stock_reserved' => 0,
                'stock_min' => max(0, (int) ($data['stock_min'] ?? 0)),
                'location_id' => $locationId,
                'unit' => trim((string) ($data['unit'] ?? 'pcs')) ?: 'pcs',
                'weight_g' => isset($data['weight_g']) && $data['weight_g'] !== '' ? (int) $data['weight_g'] : null,
                'dimensions_cm' => isset($data['dimensions_cm']) && trim((string) $data['dimensions_cm']) !== ''
                    ? trim((string) $data['dimensions_cm'])
                    : null,
                'packing_notes' => isset($data['packing_notes']) && trim((string) $data['packing_notes']) !== ''
                    ? trim((string) $data['packing_notes'])
                    : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            if ($hpp > 0) {
                HppHistory::create([
                    'product_id' => $product->id,
                    'old_hpp' => 0.00,
                    'new_hpp' => $hpp,
                    'source' => 'manual',
                    'reference_note' => 'HPP awal produk',
                    'status' => 'applied',
                    'recorded_by' => $userId,
                    'applied_by' => $userId,
                    'applied_at' => now(),
                ]);
            }

            $this->syncPriceTiers($product);

            $this->auditLogService->log(
                action: 'create',
                tableName: 'products',
                recordId: $product->id,
                oldValues: null,
                newValues: $product->fresh()->toArray(),
                reason: 'Tambah produk baru',
                userId: $userId,
            );

            return $product->fresh(['location', 'priceTiers']);
        });
    }

    /**
     * Update product master data and HPP (locked row, immutable order snapshots, audit logged).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateProduct(Product $product, array $data, int $userId, ?UploadedFile $photo = null): Product
    {
        return DB::transaction(function () use ($product, $data, $userId, $photo) {
            /** @var Product $locked */
            $locked = Product::query()->where('id', $product->id)->lockForUpdate()->firstOrFail();
            $oldValues = $locked->toArray();
            $oldHpp = round((float) $locked->hpp, 2);
            $newHpp = array_key_exists('hpp', $data) ? round((float) $data['hpp'], 2) : $oldHpp;

            $locationId = array_key_exists('location_code', $data)
                ? $this->resolveLocationId($data['location_code'])
                : $locked->location_id;

            $photoPath = $locked->photo_path;
            if (! empty($data['remove_photo']) && $photoPath) {
                Storage::disk('public')->delete($photoPath);
                $photoPath = null;
            }
            if ($photo) {
                if ($photoPath) {
                    Storage::disk('public')->delete($photoPath);
                }
                $photoPath = $photo->store('products', 'public');
            }

            $locked->update([
                'sku' => strtoupper(trim((string) $data['sku'])),
                'name' => trim((string) $data['name']),
                'category' => isset($data['category']) && trim((string) $data['category']) !== ''
                    ? trim((string) $data['category'])
                    : null,
                'barcode' => isset($data['barcode']) && trim((string) $data['barcode']) !== ''
                    ? trim((string) $data['barcode'])
                    : null,
                'photo_path' => $photoPath,
                'hpp' => $newHpp,
                'stock_min' => max(0, (int) ($data['stock_min'] ?? $locked->stock_min)),
                'location_id' => $locationId,
                'unit' => trim((string) ($data['unit'] ?? $locked->unit)) ?: 'pcs',
                'weight_g' => isset($data['weight_g']) && $data['weight_g'] !== '' ? (int) $data['weight_g'] : null,
                'dimensions_cm' => isset($data['dimensions_cm']) && trim((string) $data['dimensions_cm']) !== ''
                    ? trim((string) $data['dimensions_cm'])
                    : null,
                'packing_notes' => isset($data['packing_notes']) && trim((string) $data['packing_notes']) !== ''
                    ? trim((string) $data['packing_notes'])
                    : null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active,
            ]);

            if ($newHpp !== $oldHpp) {
                HppHistory::create([
                    'product_id' => $locked->id,
                    'old_hpp' => $oldHpp,
                    'new_hpp' => $newHpp,
                    'source' => 'manual',
                    'reference_note' => 'Ubah HPP oleh Admin',
                    'status' => 'applied',
                    'recorded_by' => $userId,
                    'applied_by' => $userId,
                    'applied_at' => now(),
                ]);
            }

            $this->syncPriceTiers($locked);

            $this->auditLogService->log(
                action: 'update',
                tableName: 'products',
                recordId: $locked->id,
                oldValues: $oldValues,
                newValues: $locked->fresh()->toArray(),
                reason: $newHpp !== $oldHpp ? 'Ubah data produk dan HPP' : 'Ubah data produk',
                userId: $userId,
            );

            return $locked->fresh(['location', 'priceTiers']);
        });
    }

    /**
     * Soft activate/deactivate a product (never hard deleted).
     */
    public function toggleActive(Product $product, int $userId): Product
    {
        return DB::transaction(function () use ($product, $userId) {
            /** @var Product $locked */
            $locked = Product::query()->where('id', $product->id)->lockForUpdate()->firstOrFail();
            $oldActive = $locked->is_active;
            $locked->is_active = ! $oldActive;
            $locked->save();

            $this->auditLogService->log(
                action: 'toggle_active',
                tableName: 'products',
                recordId: $locked->id,
                oldValues: ['is_active' => $oldActive],
                newValues: ['is_active' => $locked->is_active],
                reason: $locked->is_active ? 'Aktifkan produk' : 'Nonaktifkan produk',
                userId: $userId,
            );

            return $locked;
        });
    }

    /**
     * Apply a pending HPP suggestion from goods receipt (PRD 4.1).
     */
    public function applyHppSuggestion(Product $product, HppHistory $suggestion, int $userId): Product
    {
        return DB::transaction(function () use ($product, $suggestion, $userId) {
            /** @var Product $lockedProduct */
            $lockedProduct = Product::query()->where('id', $product->id)->lockForUpdate()->firstOrFail();
            /** @var HppHistory $lockedSuggestion */
            $lockedSuggestion = HppHistory::query()->where('id', $suggestion->id)->lockForUpdate()->firstOrFail();

            if ($lockedSuggestion->product_id !== $lockedProduct->id) {
                throw new InvalidArgumentException('Saran HPP tidak sesuai dengan produk ini.');
            }
            if ($lockedSuggestion->status !== 'pending') {
                throw new InvalidArgumentException('Saran HPP sudah diproses sebelumnya.');
            }

            $oldHpp = round((float) $lockedProduct->hpp, 2);
            $newHpp = round((float) $lockedSuggestion->new_hpp, 2);

            $lockedProduct->hpp = $newHpp;
            $lockedProduct->save();

            $lockedSuggestion->update([
                'old_hpp' => $oldHpp,
                'status' => 'applied',
                'applied_by' => $userId,
                'applied_at' => now(),
            ]);

            $this->syncPriceTiers($lockedProduct);

            $this->auditLogService->log(
                action: 'apply_hpp_suggestion',
                tableName: 'products',
                recordId: $lockedProduct->id,
                oldValues: ['hpp' => $oldHpp],
                newValues: ['hpp' => $newHpp, 'hpp_history_id' => $lockedSuggestion->id],
                reason: 'Terapkan saran HPP dari barang masuk'.($lockedSuggestion->reference_note ? " ({$lockedSuggestion->reference_note})" : ''),
                userId: $userId,
            );

            return $lockedProduct->fresh(['location', 'priceTiers']);
        });
    }

    /**
     * Ignore a pending HPP suggestion from goods receipt.
     */
    public function ignoreHppSuggestion(Product $product, HppHistory $suggestion, int $userId): HppHistory
    {
        return DB::transaction(function () use ($product, $suggestion, $userId) {
            /** @var HppHistory $lockedSuggestion */
            $lockedSuggestion = HppHistory::query()->where('id', $suggestion->id)->lockForUpdate()->firstOrFail();

            if ($lockedSuggestion->product_id !== $product->id) {
                throw new InvalidArgumentException('Saran HPP tidak sesuai dengan produk ini.');
            }
            if ($lockedSuggestion->status !== 'pending') {
                throw new InvalidArgumentException('Saran HPP sudah diproses sebelumnya.');
            }

            $lockedSuggestion->update([
                'status' => 'ignored',
                'applied_by' => $userId,
                'applied_at' => now(),
            ]);

            $this->auditLogService->log(
                action: 'ignore_hpp_suggestion',
                tableName: 'hpp_history',
                recordId: $lockedSuggestion->id,
                oldValues: ['status' => 'pending'],
                newValues: ['status' => 'ignored'],
                reason: 'Abaikan saran HPP dari barang masuk'.($lockedSuggestion->reference_note ? " ({$lockedSuggestion->reference_note})" : ''),
                userId: $userId,
            );

            return $lockedSuggestion;
        });
    }

    /**
     * Generate a unique 13-digit Code 128 compatible barcode.
     */
    public function generateUniqueBarcode(): string
    {
        do {
            $barcode = '899'.str_pad((string) random_int(1000000000, 9999999999), 10, '0', STR_PAD_LEFT);
        } while (Product::withTrashed()->where('barcode', $barcode)->exists());

        return $barcode;
    }

    /**
     * Resolve or create a Location record from a rack code (e.g., A-03-2).
     */
    public function resolveLocationId(?string $locationCode): ?int
    {
        if ($locationCode === null || trim($locationCode) === '') {
            return null;
        }

        $code = strtoupper(trim($locationCode));
        $existing = Location::query()->where('code', $code)->first();
        if ($existing) {
            return $existing->id;
        }

        $parts = explode('-', $code);
        $zone = $parts[0] ?? $code;
        $rack = $parts[1] ?? '01';
        $level = $parts[2] ?? '1';

        $location = Location::create([
            'code' => $code,
            'zone' => substr($zone, 0, 20),
            'rack' => substr($rack, 0, 20),
            'level' => substr($level, 0, 20),
            'is_active' => true,
        ]);

        return $location->id;
    }

    /**
     * Sync product_price_tiers based on PricingService (PRD 3.5).
     */
    public function syncPriceTiers(Product $product): void
    {
        $pricing = $this->pricingService->calculateSuggestedPrices((float) $product->hpp);

        ProductPriceTier::query()->where('product_id', $product->id)->delete();

        if (! $pricing['is_wholesale']) {
            return;
        }

        foreach ($pricing['tiers'] as $tier) {
            ProductPriceTier::create([
                'product_id' => $product->id,
                'tier_number' => $tier['tier'],
                'min_qty' => $tier['min_qty'],
                'price_per_pcs' => $tier['price_per_pcs'],
            ]);
        }
    }
}
