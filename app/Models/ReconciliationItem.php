<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReconciliationItem extends Model
{
    protected $fillable = [
        'reconciliation_id',
        'order_id',
        'order_no',
        'store_label',
        'total_sales',
        'estimated_payout',
        'reported_payout',
        'diff',
        'status',
    ];

    protected $casts = [
        'total_sales' => 'integer',
        'estimated_payout' => 'integer',
        'reported_payout' => 'integer',
        'diff' => 'integer',
    ];

    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(Reconciliation::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
