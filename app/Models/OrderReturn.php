<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderReturn extends Model
{
    protected $table = 'returns';

    protected $fillable = [
        'order_id',
        'reason',
        'has_marketplace_tag',
        'shipping_bearer',
        'return_shipping_cost',
        'is_shipping_cost_missing',
        'condition',
        'hpp_loss',
        'packing_loss',
        'shipping_loss',
        'evidence_paths',
        'confirmed_by',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'has_marketplace_tag' => 'boolean',
            'return_shipping_cost' => 'decimal:2',
            'is_shipping_cost_missing' => 'boolean',
            'hpp_loss' => 'decimal:2',
            'packing_loss' => 'decimal:2',
            'shipping_loss' => 'decimal:2',
            'evidence_paths' => 'array',
            'confirmed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
