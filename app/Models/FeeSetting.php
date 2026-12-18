<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'marketplace_fixed_fee',
        'refund_fixed_fee_on_return',
        'packing_fee',
        'platform_fee_pct',
        'ad_benchmark_pct',
        'return_benchmark_pct',
        'target_margin_pct',
        'wholesale_hpp_limit',
        'effective_from',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'marketplace_fixed_fee' => 'decimal:2',
            'refund_fixed_fee_on_return' => 'boolean',
            'packing_fee' => 'decimal:2',
            'platform_fee_pct' => 'decimal:2',
            'ad_benchmark_pct' => 'decimal:2',
            'return_benchmark_pct' => 'decimal:2',
            'target_margin_pct' => 'decimal:2',
            'wholesale_hpp_limit' => 'decimal:2',
            'effective_from' => 'date',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
