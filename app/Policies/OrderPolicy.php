<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin', 'cs', 'gudang');
    }

    public function view(User $user, Order $order): bool
    {
        if ($user->isAdmin() || $user->isGudang()) {
            return true;
        }

        if ($user->isCs()) {
            return $user->canAccessStore($order->store_id);
        }

        return false;
    }

    public function create(User $user, ?int $storeId = null): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isCs()) {
            return false;
        }

        return $storeId === null ? true : $user->canAccessStore($storeId);
    }

    public function update(User $user, Order $order): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isCs() || ! $user->canAccessStore($order->store_id)) {
            return false;
        }

        return $order->status_gudang === 'menunggu_packing'
            && $order->status_pesanan === 'sedang_diproses';
    }

    public function cancel(User $user, Order $order): bool
    {
        if ($user->isAdmin()) {
            return $order->status_gudang !== 'diterima_kurir'
                && $order->status_pesanan !== 'dibatalkan';
        }

        if (! $user->isCs() || ! $user->canAccessStore($order->store_id)) {
            return false;
        }

        return $order->status_gudang === 'menunggu_packing'
            && $order->status_pesanan === 'sedang_diproses';
    }

    public function correct(User $user, Order $order): bool
    {
        return $user->isAdmin();
    }

    public function updateMarketplaceStatus(User $user, Order $order): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isCs() && $user->canAccessStore($order->store_id);
    }

    public function updateWarehouseStatus(User $user, Order $order): bool
    {
        return $user->hasRole('admin', 'gudang');
    }
}
