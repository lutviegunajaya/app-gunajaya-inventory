<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderReturnItem extends Model
{
    protected $table = 'return_items';

    protected $fillable = [
        'return_id',
        'order_item_id',
        'product_id',
        'qty_order',
        'qty_returned',
        'condition',
        'hpp_snapshot',
        'hpp_loss',
    ];

    protected function casts(): array
    {
        return [
            'qty_order' => 'integer',
            'qty_returned' => 'integer',
            'hpp_snapshot' => 'decimal:2',
            'hpp_loss' => 'decimal:2',
        ];
    }

    public function orderReturn(): BelongsTo
    {
        return $this->belongsTo(OrderReturn::class, 'return_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
