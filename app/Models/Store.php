<?php

namespace App\Models;

use App\Models\Concerns\ScopedByStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Store extends Model
{
    use HasFactory, ScopedByStore, SoftDeletes;

    protected $fillable = [
        'name',
        'platform',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function userStores(): HasMany
    {
        return $this->hasMany(UserStore::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_stores')
            ->withPivot('role_context')
            ->withTimestamps();
    }

    public function operatorIklan(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_stores')
            ->wherePivot('role_context', 'operator_iklan')
            ->withPivot('role_context')
            ->withTimestamps();
    }

    public function feeSettings(): HasMany
    {
        return $this->hasMany(FeeSetting::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function adCosts(): HasMany
    {
        return $this->hasMany(AdCost::class);
    }

    public function bulkImports(): HasMany
    {
        return $this->hasMany(BulkImport::class);
    }
}
