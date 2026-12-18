<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'type',
        'qty',
        'balance_physical_after',
        'balance_reserved_after',
        'reference_type',
        'reference_id',
        'user_id',
        'reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'balance_physical_after' => 'integer',
            'balance_reserved_after' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
