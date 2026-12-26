<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'theme',
        'is_active',
        'must_change_password',
        'failed_login_attempts',
        'locked_until',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'failed_login_attempts' => 'integer',
            'locked_until' => 'datetime',
        ];
    }

    public function userStores(): HasMany
    {
        return $this->hasMany(UserStore::class);
    }

    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class, 'user_stores')
            ->withPivot('role_context')
            ->withTimestamps();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'cs_id');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function handoverLogs(): HasMany
    {
        return $this->hasMany(HandoverLog::class);
    }

    public function bulkImports(): HasMany
    {
        return $this->hasMany(BulkImport::class);
    }

    public function adCosts(): HasMany
    {
        return $this->hasMany(AdCost::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function hasRole(string|Role ...$roles): bool
    {
        $allowed = array_map(
            static fn (string|Role $role): string => $role instanceof Role ? $role->value : $role,
            $roles,
        );

        return in_array($this->role, $allowed, true);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin->value;
    }

    public function isCs(): bool
    {
        return $this->role === Role::Cs->value;
    }

    public function isGudang(): bool
    {
        return $this->role === Role::Gudang->value;
    }

    public function isOperatorIklan(): bool
    {
        return $this->role === Role::OperatorIklan->value;
    }

    public function roleLabel(): string
    {
        return Role::tryFrom($this->role)?->label() ?? $this->role;
    }

    /**
     * Get store IDs accessible by this user based on role and user_stores relation.
     *
     * @return list<int>
     */
    public function accessibleStoreIds(): array
    {
        if ($this->isAdmin() || $this->isGudang()) {
            return Store::query()->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return $this->userStores()
            ->where('role_context', $this->role)
            ->whereHas('store', fn ($q) => $q->where('is_active', true))
            ->pluck('store_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function canAccessStore(int $storeId): bool
    {
        if ($this->isAdmin() || $this->isGudang()) {
            return true;
        }

        return $this->userStores()
            ->where('store_id', $storeId)
            ->where('role_context', $this->role)
            ->exists();
    }
}
