<?php

namespace App\Policies;

use App\Models\AdCost;
use App\Models\User;

class AdCostPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin', 'cs', 'operator_iklan');
    }

    public function view(User $user, AdCost $adCost): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->hasRole('cs', 'operator_iklan')) {
            return $user->canAccessStore($adCost->store_id);
        }

        return false;
    }

    public function create(User $user, ?int $storeId = null): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isOperatorIklan()) {
            return false;
        }

        return $storeId === null ? true : $user->canAccessStore($storeId);
    }

    public function update(User $user, AdCost $adCost): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isOperatorIklan() && $user->canAccessStore($adCost->store_id);
    }
}
