<?php

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\StoreAccessMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            AuthenticateSession::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'password.changed' => EnsurePasswordChanged::class,
            'store.access' => StoreAccessMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, \Throwable $exception, \Illuminate\Http\Request $request) {
            $status = $response->getStatusCode();

            if (! in_array($status, [403, 404, 419, 500, 503], true)) {
                return $response;
            }

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return $response;
            }

            $correlationId = null;
            if ($status >= 500) {
                $correlationId = sprintf(
                    'E-%s-%s',
                    now('Asia/Jakarta')->format('Ymd'),
                    strtoupper(substr(bin2hex(random_bytes(2)), 0, 4))
                );
                \Illuminate\Support\Facades\Log::error("[{$correlationId}] {$exception->getMessage()}", [
                    'correlation_id' => $correlationId,
                    'url' => $request->fullUrl(),
                    'user_id' => $request->user()?->id,
                    'exception' => $exception,
                ]);
            }

            if ($status === 419) {
                return back()->with('error', 'Sesi halaman kedaluwarsa (419). Silakan coba lagi.');
            }

            if ($status === 500 && app()->environment('local', 'testing') && config('app.debug')) {
                return $response;
            }

            return \Inertia\Inertia::render('Errors/ErrorPage', [
                'status' => $status,
                'correlationId' => $correlationId,
            ])->toResponse($request)->setStatusCode($status);
        });
    })->create();
