<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id',
        'qty',
        'harga_jual_per_pcs',
        'hpp_snapshot',
        'subtotal',
        'scanned_qty',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'harga_jual_per_pcs' => 'decimal:2',
            'hpp_snapshot' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'scanned_qty' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
