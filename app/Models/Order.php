<?php

namespace App\Models;

use App\Models\Concerns\ScopedByStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory, ScopedByStore;

    protected $fillable = [
        'store_id',
        'cs_id',
        'courier_id',
        'no_pesanan',
        'tanggal',
        'nama_penerima',
        'no_resi',
        'shipping_label_path',
        'label_print_count',
        'label_last_printed_at',
        'ship_by_date',
        'catatan',
        'data_source',
        'last_updated_source',
        'last_source_updated_at',
        'marketplace_status',
        'status_gudang',
        'status_pesanan',
        'pickup_session',
        'warehouse_status_changed_at',
        'marketplace_status_changed_at',
        'rts_flag',
        'rts_detected_at',
        'rts_followup_status',
        'total_jual',
        'total_hpp',
        'platform_fee_pct_snapshot',
        'platform_fee_amount',
        'marketplace_fixed_fee_snapshot',
        'refund_fixed_fee_snapshot',
        'packing_fee_snapshot',
        'ad_benchmark_pct_snapshot',
        'return_benchmark_pct_snapshot',
        'target_margin_pct_snapshot',
        'ad_cost_allocated',
        'is_ad_synced',
        'return_loss_total',
        'net_profit',
        'margin_pct',
        'escrow_gross',
        'escrow_fees',
        'escrow_payout_actual',
        'escrow_diff_amount',
        'escrow_reconciled_at',
        'warning_type',
        'cs_warning_reason',
        'is_reviewed_by_admin',
        'admin_review_notes',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'warehouse_status_changed_at' => 'datetime',
            'marketplace_status_changed_at' => 'datetime',
            'last_source_updated_at' => 'datetime',
            'ship_by_date' => 'datetime',
            'label_print_count' => 'integer',
            'label_last_printed_at' => 'datetime',
            'rts_flag' => 'boolean',
            'rts_detected_at' => 'datetime',
            'total_jual' => 'decimal:2',
            'total_hpp' => 'decimal:2',
            'platform_fee_pct_snapshot' => 'decimal:2',
            'platform_fee_amount' => 'decimal:2',
            'marketplace_fixed_fee_snapshot' => 'decimal:2',
            'refund_fixed_fee_snapshot' => 'boolean',
            'packing_fee_snapshot' => 'decimal:2',
            'ad_benchmark_pct_snapshot' => 'decimal:2',
            'return_benchmark_pct_snapshot' => 'decimal:2',
            'target_margin_pct_snapshot' => 'decimal:2',
            'ad_cost_allocated' => 'decimal:2',
            'is_ad_synced' => 'boolean',
            'return_loss_total' => 'decimal:2',
            'net_profit' => 'decimal:2',
            'margin_pct' => 'decimal:2',
            'escrow_gross' => 'decimal:2',
            'escrow_fees' => 'decimal:2',
            'escrow_payout_actual' => 'decimal:2',
            'escrow_diff_amount' => 'decimal:2',
            'escrow_reconciled_at' => 'datetime',
            'is_reviewed_by_admin' => 'boolean',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function cs(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cs_id');
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(OrderStatusLog::class);
    }

    public function handoverLogs(): HasMany
    {
        return $this->hasMany(HandoverLog::class);
    }

    public function orderReturn(): HasOne
    {
        return $this->hasOne(OrderReturn::class);
    }
}
