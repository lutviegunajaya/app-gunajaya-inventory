<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductPriceTier extends Model
{
    protected $fillable = [
        'product_id',
        'tier_number',
        'min_qty',
        'price_per_pcs',
    ];

    protected function casts(): array
    {
        return [
            'tier_number' => 'integer',
            'min_qty' => 'integer',
            'price_per_pcs' => 'decimal:2',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
