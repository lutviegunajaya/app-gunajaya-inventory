<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reconciliation extends Model
{
    protected $fillable = [
        'user_id',
        'platform',
        'filename',
        'total_rows',
        'matched_count',
        'mismatch_count',
        'held_return_count',
        'missing_in_app_count',
        'total_sales',
        'total_estimated_payout',
        'total_reported_payout',
        'total_diff',
    ];

    protected $casts = [
        'total_rows' => 'integer',
        'matched_count' => 'integer',
        'mismatch_count' => 'integer',
        'held_return_count' => 'integer',
        'missing_in_app_count' => 'integer',
        'total_sales' => 'integer',
        'total_estimated_payout' => 'integer',
        'total_reported_payout' => 'integer',
        'total_diff' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReconciliationItem::class);
    }
}
