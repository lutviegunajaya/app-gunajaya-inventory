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
        'sync_mode',
        'allow_api_arrange_shipment',
        'allow_api_bulk_arrange_shipment',
        'external_shop_id',
        'credentials_encrypted',
        'access_token_expires_at',
        'refresh_token_expires_at',
        'auth_expire_at',
        'last_synced_at',
        'sync_status',
        'is_active',
    ];

    protected $hidden = [
        'credentials_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'allow_api_arrange_shipment' => 'boolean',
            'allow_api_bulk_arrange_shipment' => 'boolean',
            'credentials_encrypted' => 'encrypted:array',
            'access_token_expires_at' => 'datetime',
            'refresh_token_expires_at' => 'datetime',
            'auth_expire_at' => 'datetime',
            'last_synced_at' => 'datetime',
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

    public function webhookLogs(): HasMany
    {
        return $this->hasMany(MarketplaceWebhookLog::class);
    }

    public function hasConfiguredPlatformCredentials(): bool
    {
        return match ($this->platform) {
            'shopee' => ! empty(config('marketplace.shopee.partner_id'))
                && ! empty(config('marketplace.shopee.partner_key')),
            'tiktok', 'tiktok_shop' => ! empty(config('marketplace.tiktok.app_key'))
                && ! empty(config('marketplace.tiktok.app_secret')),
            default => false,
        };
    }

    public function hasValidOauth(): bool
    {
        $credentials = $this->credentials_encrypted ?? [];
        $hasAccessToken = ! empty($credentials['access_token'] ?? null);

        if (! $hasAccessToken) {
            return false;
        }

        if ($this->auth_expire_at !== null && $this->auth_expire_at->isPast()) {
            return false;
        }

        return true;
    }

    public function canEnableApiArrangeShipment(): bool
    {
        return in_array($this->platform, ['shopee', 'tiktok', 'tiktok_shop'], true)
            && ($this->sync_mode ?? 'manual_only') !== 'manual_only'
            && $this->hasConfiguredPlatformCredentials()
            && $this->hasValidOauth();
    }
}
