<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

trait ScopedByStore
{
    /**
     * Scope query results to stores accessible by the given user.
     * CS and Operator Iklan are restricted to their user_stores assignments.
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        $column = $this->getTable() === 'stores' ? 'id' : 'store_id';

        if ($user->isGudang()) {
            return $query;
        }

        $storeIds = $user->accessibleStoreIds();

        if ($storeIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn($this->getTable().'.'.$column, $storeIds);
    }
}
