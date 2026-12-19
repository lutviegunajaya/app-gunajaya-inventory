<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReassignStoreRequest;
use App\Http\Requests\Admin\ResetUserPasswordRequest;
use App\Http\Requests\Admin\StoreStoreRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateStoreRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\Store;
use App\Models\User;
use App\Services\UserStoreService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserStoreController extends Controller
{
    public function __construct(
        protected UserStoreService $userStoreService,
    ) {}

    public function index(): Response
    {
        $users = User::query()
            ->with(['stores' => fn ($q) => $q->select('stores.id', 'stores.name', 'stores.platform', 'stores.is_active')])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'role' => $u->role,
                'role_label' => $u->roleLabel(),
                'is_active' => $u->is_active,
                'must_change_password' => $u->must_change_password,
                'locked_until' => $u->locked_until?->toIso8601String(),
                'stores' => $u->stores->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'platform' => $s->platform,
                    'role_context' => $s->pivot->role_context,
                ])->values(),
            ]);

        $stores = Store::query()
            ->with(['userStores.user:id,name,username,role,is_active'])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(function (Store $store) {
                $csAssignment = $store->userStores->firstWhere('role_context', Role::Cs->value);
                $opAssignment = $store->userStores->firstWhere('role_context', Role::OperatorIklan->value);

                return [
                    'id' => $store->id,
                    'name' => $store->name,
                    'platform' => $store->platform,
                    'is_active' => $store->is_active,
                    'cs' => $csAssignment?->user ? [
                        'id' => $csAssignment->user->id,
                        'name' => $csAssignment->user->name,
                    ] : null,
                    'operator' => $opAssignment?->user ? [
                        'id' => $opAssignment->user->id,
                        'name' => $opAssignment->user->name,
                    ] : null,
                ];
            });

        return Inertia::render('Admin/UsersStores/Index', [
            'users' => $users,
            'stores' => $stores,
            'roles' => collect(Role::cases())->map(fn (Role $r) => [
                'value' => $r->value,
                'label' => $r->label(),
            ])->values(),
        ]);
    }

    public function storeUser(StoreUserRequest $request): RedirectResponse
    {
        $this->userStoreService->createUser($request->validated(), $request->user()->id);

        return back()->with('success', 'Pengguna berhasil ditambahkan.');
    }

    public function updateUser(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->userStoreService->updateUser($user, $request->validated(), $request->user()->id);

        return back()->with('success', 'Data pengguna berhasil diperbarui.');
    }

    public function toggleUserActive(Request $request, User $user): RedirectResponse
    {
        $updated = $this->userStoreService->toggleUserActive($user, $request->user()->id);

        return back()->with(
            'success',
            $updated->is_active ? "Pengguna {$updated->name} diaktifkan." : "Pengguna {$updated->name} dinonaktifkan."
        );
    }

    public function resetUserPassword(ResetUserPasswordRequest $request, User $user): RedirectResponse
    {
        $this->userStoreService->resetUserPassword(
            $user,
            $request->validated()['temporary_password'],
            $request->user()->id,
        );

        return back()->with('success', "Password {$user->name} direset. Pengguna wajib mengganti password saat login berikutnya.");
    }

    public function storeStore(StoreStoreRequest $request): RedirectResponse
    {
        $this->userStoreService->createStore($request->validated(), $request->user()->id);

        return back()->with('success', 'Toko berhasil ditambahkan.');
    }

    public function updateStore(UpdateStoreRequest $request, Store $store): RedirectResponse
    {
        $this->userStoreService->updateStore($store, $request->validated(), $request->user()->id);

        return back()->with('success', 'Data toko berhasil diperbarui.');
    }

    public function toggleStoreActive(Request $request, Store $store): RedirectResponse
    {
        $updated = $this->userStoreService->toggleStoreActive($store, $request->user()->id);

        return back()->with(
            'success',
            $updated->is_active ? "Toko {$updated->name} diaktifkan." : "Toko {$updated->name} dinonaktifkan."
        );
    }

    public function reassignStore(ReassignStoreRequest $request, Store $store): RedirectResponse
    {
        $validated = $request->validated();
        $this->userStoreService->reassignStore(
            $store,
            isset($validated['cs_id']) ? (int) $validated['cs_id'] : null,
            isset($validated['operator_id']) ? (int) $validated['operator_id'] : null,
            $request->user()->id,
        );

        return back()->with('success', "Penugasan toko {$store->name} berhasil diperbarui dan dicatat di audit log.");
    }
}
