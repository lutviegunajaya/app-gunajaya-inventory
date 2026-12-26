<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        $assignedStores = [];
        if ($user !== null && ($user->isCs() || $user->isOperatorIklan())) {
            $assignedStores = $user->stores()
                ->wherePivot('role_context', $user->role)
                ->where('stores.is_active', true)
                ->select('stores.id', 'stores.name', 'stores.platform')
                ->orderBy('stores.name')
                ->get()
                ->map(fn ($store) => [
                    'id' => $store->id,
                    'name' => $store->name,
                    'platform' => $store->platform,
                ])
                ->all();
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user !== null ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'role' => $user->role,
                    'role_label' => $user->roleLabel(),
                    'theme' => $user->theme ?? 'light',
                    'is_active' => $user->is_active,
                    'must_change_password' => $user->must_change_password,
                    'assigned_stores' => $assignedStores,
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
        ];
    }
}
