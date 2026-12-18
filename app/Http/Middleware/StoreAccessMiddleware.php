<?php

namespace App\Http\Middleware;

use App\Models\Store;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StoreAccessMiddleware
{
    /**
     * Verify that CS and Operator Iklan can only access stores assigned to them via user_stores.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        if ($user->isAdmin() || $user->isGudang()) {
            return $next($request);
        }

        $routeStore = $request->route('store');
        $storeId = $routeStore instanceof Store
            ? $routeStore->id
            : ($routeStore ?? $request->input('store_id'));

        if ($storeId !== null && $storeId !== '' && ! $user->canAccessStore((int) $storeId)) {
            abort(403, 'Anda tidak memiliki akses ke toko ini.');
        }

        return $next($request);
    }
}
