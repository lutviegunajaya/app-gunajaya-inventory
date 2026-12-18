<?php

namespace App\Models;

use App\Models\Concerns\ScopedByStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdCost extends Model
{
    use HasFactory, ScopedByStore;

    protected $fillable = [
        'store_id',
        'ad_date',
        'input_date',
        'spend',
        'clicks',
        'ad_orders',
        'marketplace_reported_gmv',
        'daily_budget_cap',
        'source',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'ad_date' => 'date',
            'input_date' => 'date',
            'spend' => 'decimal:2',
            'clicks' => 'integer',
            'ad_orders' => 'integer',
            'marketplace_reported_gmv' => 'decimal:2',
            'daily_budget_cap' => 'decimal:2',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
