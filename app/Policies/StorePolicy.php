<?php

namespace App\Policies;

use App\Models\Store;
use App\Models\User;

class StorePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Store $store): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->isAdmin() || $user->isGudang()) {
            return true;
        }

        return $user->canAccessStore($store->id);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Store $store): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Store $store): bool
    {
        return $user->isAdmin();
    }
}
