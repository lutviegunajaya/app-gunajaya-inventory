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
use App\Jobs\Marketplace\PollMarketplaceFallbackOrdersJob;
use App\Models\AuditLog;
use App\Models\MarketplaceWebhookLog;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\UserStoreService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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

        $warningDays = (int) config('marketplace.auth_expire_warning_days', 14);

        $stores = Store::query()
            ->with([
                'userStores.user:id,name,username,role,is_active',
                'webhookLogs' => fn ($q) => $q->latest('id')->limit(1),
            ])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(function (Store $store) use ($warningDays) {
                $csAssignment = $store->userStores->firstWhere('role_context', Role::Cs->value);
                $opAssignment = $store->userStores->firstWhere('role_context', Role::OperatorIklan->value);
                $latestWebhook = $store->webhookLogs->first();
                $daysLeft = $store->auth_expire_at
                    ? (int) now()->startOfDay()->diffInDays($store->auth_expire_at->startOfDay(), false)
                    : null;

                return [
                    'id' => $store->id,
                    'name' => $store->name,
                    'platform' => $store->platform,
                    'is_active' => $store->is_active,
                    'sync_mode' => $store->sync_mode ?? 'manual_only',
                    'auth_expire_at' => $store->auth_expire_at?->toIso8601String(),
                    'auth_expire_days_left' => $daysLeft,
                    'is_auth_expiring_soon' => $daysLeft !== null && $daysLeft <= $warningDays,
                    'has_access_token' => ! empty($store->access_token),
                    'access_token_expires_at' => $store->access_token_expires_at?->toIso8601String(),
                    'last_webhook_at' => $latestWebhook?->created_at?->toIso8601String(),
                    'last_webhook_status' => $latestWebhook?->status,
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

        $failedLogs = MarketplaceWebhookLog::query()
            ->with('store:id,name')
            ->where('status', 'failed')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (MarketplaceWebhookLog $log) => [
                'id' => $log->id,
                'store_name' => $log->store?->name ?? '-',
                'provider' => $log->provider,
                'event_code' => $log->event_code,
                'error_code' => sprintf('WH-%s-%d', strtoupper((string) $log->provider), $log->id),
                'error_message' => $log->error_message ?? 'Unknown error',
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        $orderSummary = [
            'unpaid_count' => Order::query()->where('status_gudang', 'unpaid_archive')->count(),
            'cancelled_count' => Order::query()->where('status_gudang', 'cancelled_archive')->count(),
            'rts_followup_overdue_count' => Order::query()
                ->where('rts_followup_status', 'pending')
                ->where('updated_at', '<', now()->subHours(24))
                ->count(),
        ];

        return Inertia::render('Admin/UsersStores/Index', [
            'users' => $users,
            'stores' => $stores,
            'roles' => collect(Role::cases())->map(fn (Role $r) => [
                'value' => $r->value,
                'label' => $r->label(),
            ])->values(),
            'observability' => [
                'failed_logs' => $failedLogs,
                'order_summary' => $orderSummary,
            ],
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

    public function updateSyncMode(Request $request, Store $store): RedirectResponse
    {
        $validated = $request->validate([
            'sync_mode' => ['required', 'in:manual_only,api_active,hybrid_fallback'],
        ]);

        $oldMode = $store->sync_mode;
        $store->update(['sync_mode' => $validated['sync_mode']]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'store_sync_mode_updated',
            'table_name' => 'stores',
            'record_id' => $store->id,
            'old_values' => ['sync_mode' => $oldMode],
            'new_values' => ['sync_mode' => $validated['sync_mode']],
        ]);

        return back()->with('success', "Mode sinkronisasi {$store->name} diubah ke {$validated['sync_mode']}.");
    }

    public function reauthorizeStore(Request $request, Store $store): RedirectResponse
    {
        $oldExpire = $store->auth_expire_at?->toIso8601String();
        $newExpire = now()->addDays(365);

        $store->update(['auth_expire_at' => $newExpire]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'store_reauthorized',
            'table_name' => 'stores',
            'record_id' => $store->id,
            'old_values' => ['auth_expire_at' => $oldExpire],
            'new_values' => ['auth_expire_at' => $newExpire->toIso8601String()],
        ]);

        return back()->with('success', "Otorisasi {$store->name} diperpanjang 365 hari.");
    }

    public function triggerManualSync(Request $request, Store $store): RedirectResponse
    {
        if (($store->sync_mode ?? 'manual_only') === 'manual_only') {
            return back()->with('error', "Toko {$store->name} masih dalam mode manual_only.");
        }

        $rateKey = "manual-sync:{$store->id}";
        if (RateLimiter::tooManyAttempts($rateKey, 1)) {
            $seconds = RateLimiter::availableIn($rateKey);

            return back()->with('error', "Sync manual {$store->name} dibatasi. Coba lagi dalam {$seconds} detik.");
        }

        RateLimiter::hit($rateKey, 60);
        PollMarketplaceFallbackOrdersJob::dispatch();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'store_manual_sync_triggered',
            'table_name' => 'stores',
            'record_id' => $store->id,
            'old_values' => null,
            'new_values' => ['sync_mode' => $store->sync_mode],
        ]);

        return back()->with('success', "Sinkronisasi manual untuk {$store->name} telah dijadwalkan.");
    }
}
