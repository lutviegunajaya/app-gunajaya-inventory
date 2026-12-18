<?php

namespace App\Models;

use App\Models\Concerns\ScopedByStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BulkImport extends Model
{
    use ScopedByStore;

    protected $fillable = [
        'user_id',
        'store_id',
        'type',
        'filename',
        'total_rows',
        'success_count',
        'failed_count',
        'error_file_path',
    ];

    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'success_count' => 'integer',
            'failed_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
