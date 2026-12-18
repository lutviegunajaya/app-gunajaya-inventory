<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HppHistory extends Model
{
    protected $table = 'hpp_history';

    protected $fillable = [
        'product_id',
        'old_hpp',
        'new_hpp',
        'source',
        'reference_note',
        'supplier',
        'status',
        'recorded_by',
        'applied_by',
        'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'old_hpp' => 'decimal:2',
            'new_hpp' => 'decimal:2',
            'applied_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function applier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }
}
