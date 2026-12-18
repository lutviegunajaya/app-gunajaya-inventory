<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'sku',
        'name',
        'category',
        'barcode',
        'photo_path',
        'hpp',
        'stock_physical',
        'stock_reserved',
        'stock_min',
        'location_id',
        'unit',
        'weight_g',
        'dimensions_cm',
        'packing_notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'hpp' => 'decimal:2',
            'stock_physical' => 'integer',
            'stock_reserved' => 'integer',
            'stock_min' => 'integer',
            'weight_g' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getStockAvailableAttribute(): int
    {
        return max(0, $this->stock_physical - $this->stock_reserved);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function priceTiers(): HasMany
    {
        return $this->hasMany(ProductPriceTier::class)->orderBy('tier_number');
    }

    public function hppHistories(): HasMany
    {
        return $this->hasMany(HppHistory::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function stockOpnames(): HasMany
    {
        return $this->hasMany(StockOpname::class);
    }
}
