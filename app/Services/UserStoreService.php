<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserStoreService
{
    public function __construct(
        protected AuditLogService $auditLog,
    ) {}

    /**
     * Create a new user with optional store assignments (for cs / operator_iklan).
     *
     * @param  array<string, mixed>  $data
     */
    public function createUser(array $data, int $actorId): User
    {
        return DB::transaction(function () use ($data, $actorId): User {
            $user = User::create([
                'name' => $data['name'],
                'username' => $data['username'],
                'password' => Hash::make($data['temporary_password']),
                'role' => $data['role'],
                'is_active' => true,
                'must_change_password' => true,
            ]);

            $storeIds = $data['store_ids'] ?? [];
            if (in_array($user->role, [Role::Cs->value, Role::OperatorIklan->value], true) && count($storeIds) > 0) {
                $this->syncUserStores($user, $storeIds, $actorId);
            }

            $this->auditLog->log(
                action: 'user.created',
                tableName: 'users',
                recordId: $user->id,
                oldValues: null,
                newValues: [
                    'name' => $user->name,
                    'username' => $user->username,
                    'role' => $user->role,
                    'is_active' => $user->is_active,
                    'store_ids' => $storeIds,
                ],
                userId: $actorId,
            );

            return $user->load('stores');
        });
    }

    /**
     * Update an existing user and optionally their store assignments.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateUser(User $user, array $data, int $actorId): User
    {
        return DB::transaction(function () use ($user, $data, $actorId): User {
            $oldValues = [
                'name' => $user->name,
                'username' => $user->username,
                'role' => $user->role,
                'is_active' => $user->is_active,
                'store_ids' => $user->stores()->pluck('stores.id')->all(),
            ];

            $user->update([
                'name' => $data['name'],
                'username' => $data['username'],
                'role' => $data['role'],
            ]);

            if (! in_array($user->role, [Role::Cs->value, Role::OperatorIklan->value], true)) {
                UserStore::query()->where('user_id', $user->id)->delete();
            } elseif (array_key_exists('store_ids', $data)) {
                // Clean up assignments from previous role_context if role changed
                UserStore::query()
                    ->where('user_id', $user->id)
                    ->where('role_context', '!=', $user->role)
                    ->delete();

                $this->syncUserStores($user, $data['store_ids'] ?? [], $actorId);
            }

            $this->auditLog->log(
                action: 'user.updated',
                tableName: 'users',
                recordId: $user->id,
                oldValues: $oldValues,
                newValues: [
                    'name' => $user->name,
                    'username' => $user->username,
                    'role' => $user->role,
                    'is_active' => $user->is_active,
                    'store_ids' => $user->stores()->pluck('stores.id')->all(),
                ],
                userId: $actorId,
            );

            return $user->load('stores');
        });
    }

    /**
     * Toggle user active status (soft deactivate/activate).
     */
    public function toggleUserActive(User $user, int $actorId): User
    {
        if ($user->id === $actorId && $user->is_active) {
            throw ValidationException::withMessages([
                'user' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.',
            ]);
        }

        return DB::transaction(function () use ($user, $actorId): User {
            $oldActive = $user->is_active;
            $user->update(['is_active' => ! $oldActive]);

            $this->auditLog->log(
                action: $user->is_active ? 'user.activated' : 'user.deactivated',
                tableName: 'users',
                recordId: $user->id,
                oldValues: ['is_active' => $oldActive],
                newValues: ['is_active' => $user->is_active],
                userId: $actorId,
            );

            return $user;
        });
    }

    /**
     * Reset a user's password to a temporary password (forces change on next login).
     */
    public function resetUserPassword(User $user, string $temporaryPassword, int $actorId): void
    {
        DB::transaction(function () use ($user, $temporaryPassword, $actorId): void {
            $user->update([
                'password' => Hash::make($temporaryPassword),
                'must_change_password' => true,
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ]);

            $this->auditLog->log(
                action: 'user.password_reset',
                tableName: 'users',
                recordId: $user->id,
                oldValues: null,
                newValues: ['must_change_password' => true],
                reason: 'Reset password sementara oleh admin',
                userId: $actorId,
            );
        });
    }

    /**
     * Create a new store with optional CS and Operator Iklan assignment.
     *
     * @param  array<string, mixed>  $data
     */
    public function createStore(array $data, int $actorId): Store
    {
        return DB::transaction(function () use ($data, $actorId): Store {
            $store = Store::create([
                'name' => $data['name'],
                'platform' => $data['platform'],
                'is_active' => true,
            ]);

            if (! empty($data['cs_id'])) {
                $this->assignStoreRole($store, (int) $data['cs_id'], Role::Cs->value, false, $actorId);
            }

            if (! empty($data['operator_id'])) {
                $this->assignStoreRole($store, (int) $data['operator_id'], Role::OperatorIklan->value, false, $actorId);
            }

            $this->auditLog->log(
                action: 'store.created',
                tableName: 'stores',
                recordId: $store->id,
                oldValues: null,
                newValues: [
                    'name' => $store->name,
                    'platform' => $store->platform,
                    'cs_id' => $data['cs_id'] ?? null,
                    'operator_id' => $data['operator_id'] ?? null,
                ],
                userId: $actorId,
            );

            return $store;
        });
    }

    /**
     * Update a store and its CS / Operator Iklan assignments.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateStore(Store $store, array $data, int $actorId): Store
    {
        return DB::transaction(function () use ($store, $data, $actorId): Store {
            $oldValues = [
                'name' => $store->name,
                'platform' => $store->platform,
            ];

            $store->update([
                'name' => $data['name'],
                'platform' => $data['platform'],
            ]);

            $allowReassign = (bool) ($data['allow_reassign'] ?? false);

            if (array_key_exists('cs_id', $data)) {
                if ($data['cs_id'] === null) {
                    UserStore::query()
                        ->where('store_id', $store->id)
                        ->where('role_context', Role::Cs->value)
                        ->delete();
                } else {
                    $this->assignStoreRole($store, (int) $data['cs_id'], Role::Cs->value, $allowReassign, $actorId);
                }
            }

            if (array_key_exists('operator_id', $data)) {
                if ($data['operator_id'] === null) {
                    UserStore::query()
                        ->where('store_id', $store->id)
                        ->where('role_context', Role::OperatorIklan->value)
                        ->delete();
                } else {
                    $this->assignStoreRole($store, (int) $data['operator_id'], Role::OperatorIklan->value, $allowReassign, $actorId);
                }
            }

            $this->auditLog->log(
                action: 'store.updated',
                tableName: 'stores',
                recordId: $store->id,
                oldValues: $oldValues,
                newValues: [
                    'name' => $store->name,
                    'platform' => $store->platform,
                    'cs_id' => $data['cs_id'] ?? null,
                    'operator_id' => $data['operator_id'] ?? null,
                ],
                userId: $actorId,
            );

            return $store;
        });
    }

    /**
     * Toggle store active status (soft deactivate/activate).
     */
    public function toggleStoreActive(Store $store, int $actorId): Store
    {
        return DB::transaction(function () use ($store, $actorId): Store {
            $oldActive = $store->is_active;
            $store->update(['is_active' => ! $oldActive]);

            $this->auditLog->log(
                action: $store->is_active ? 'store.activated' : 'store.deactivated',
                tableName: 'stores',
                recordId: $store->id,
                oldValues: ['is_active' => $oldActive],
                newValues: ['is_active' => $store->is_active],
                userId: $actorId,
            );

            return $store;
        });
    }

    /**
     * Reassign a store's CS and/or Operator Iklan explicitly (from Penugasan Toko tab).
     */
    public function reassignStore(Store $store, ?int $csId, ?int $operatorId, int $actorId): void
    {
        DB::transaction(function () use ($store, $csId, $operatorId, $actorId): void {
            $oldCs = UserStore::query()
                ->where('store_id', $store->id)
                ->where('role_context', Role::Cs->value)
                ->value('user_id');
            $oldOp = UserStore::query()
                ->where('store_id', $store->id)
                ->where('role_context', Role::OperatorIklan->value)
                ->value('user_id');

            if ($csId === null) {
                UserStore::query()
                    ->where('store_id', $store->id)
                    ->where('role_context', Role::Cs->value)
                    ->delete();
            } else {
                $this->assignStoreRole($store, $csId, Role::Cs->value, true, $actorId);
            }

            if ($operatorId === null) {
                UserStore::query()
                    ->where('store_id', $store->id)
                    ->where('role_context', Role::OperatorIklan->value)
                    ->delete();
            } else {
                $this->assignStoreRole($store, $operatorId, Role::OperatorIklan->value, true, $actorId);
            }

            $this->auditLog->log(
                action: 'store.reassigned',
                tableName: 'user_stores',
                recordId: $store->id,
                oldValues: ['cs_id' => $oldCs, 'operator_id' => $oldOp],
                newValues: ['cs_id' => $csId, 'operator_id' => $operatorId],
                userId: $actorId,
            );
        });
    }

    /**
     * Sync stores for a CS or Operator Iklan user, rejecting stores already held by another user.
     *
     * @param  list<int>  $storeIds
     */
    protected function syncUserStores(User $user, array $storeIds, int $actorId): void
    {
        $roleContext = $user->role;
        $storeIds = array_values(array_unique(array_map('intval', $storeIds)));

        if (count($storeIds) > 0) {
            $conflicts = UserStore::query()
                ->with(['store', 'user'])
                ->whereIn('store_id', $storeIds)
                ->where('role_context', $roleContext)
                ->where('user_id', '!=', $user->id)
                ->lockForUpdate()
                ->get();

            if ($conflicts->isNotEmpty()) {
                $first = $conflicts->first();
                $roleLabel = $roleContext === Role::Cs->value ? 'CS' : 'operator';
                throw ValidationException::withMessages([
                    'store_ids' => "Ditolak: {$first->store->name} sudah dikelola {$roleLabel} {$first->user->name}. Pindahkan dulu dari {$first->user->name}.",
                ]);
            }
        }

        UserStore::query()
            ->where('user_id', $user->id)
            ->where('role_context', $roleContext)
            ->whereNotIn('store_id', $storeIds)
            ->delete();

        foreach ($storeIds as $storeId) {
            UserStore::query()->updateOrCreate(
                [
                    'store_id' => $storeId,
                    'role_context' => $roleContext,
                ],
                [
                    'user_id' => $user->id,
                ]
            );
        }
    }

    /**
     * Assign a single user to a store for a specific role_context.
     */
    protected function assignStoreRole(
        Store $store,
        int $userId,
        string $roleContext,
        bool $allowReassign,
        int $actorId,
    ): void {
        $existing = UserStore::query()
            ->with('user')
            ->where('store_id', $store->id)
            ->where('role_context', $roleContext)
            ->lockForUpdate()
            ->first();

        if ($existing && $existing->user_id !== $userId && ! $allowReassign) {
            $roleLabel = $roleContext === Role::Cs->value ? 'CS' : 'operator';
            throw ValidationException::withMessages([
                'store_assignment' => "Ditolak: {$store->name} sudah dikelola {$roleLabel} {$existing->user->name}. Pindahkan dulu dari {$existing->user->name}.",
            ]);
        }

        $targetUser = User::query()->findOrFail($userId);
        if ($targetUser->role !== $roleContext) {
            throw ValidationException::withMessages([
                'store_assignment' => "Pengguna {$targetUser->name} bukan berperan sebagai {$roleContext}.",
            ]);
        }

        UserStore::query()->updateOrCreate(
            [
                'store_id' => $store->id,
                'role_context' => $roleContext,
            ],
            [
                'user_id' => $userId,
            ]
        );
    }
}
