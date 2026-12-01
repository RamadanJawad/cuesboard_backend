<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Run before routing and API middleware so route misses, throttles and
        // authentication failures all share the same request start context.
        $middleware->prepend(\App\Http\Middleware\ApiRequestLogger::class);

        // This callback also runs while the console kernel is resolving, before
        // the config service is available. Read the injected env value here.
        $trustedProxies = env('TRUSTED_PROXIES') ?: null;
        if ($trustedProxies !== null) {
            $middleware->trustProxies(
                at: $trustedProxies,
                headers: Request::HEADER_X_FORWARDED_FOR
                    | Request::HEADER_X_FORWARDED_HOST
                    | Request::HEADER_X_FORWARDED_PORT
                    | Request::HEADER_X_FORWARDED_PROTO
                    | Request::HEADER_X_FORWARDED_PREFIX,
            );
        }

        $middleware->alias([
            'admin.web' => \App\Http\Middleware\EnsureAdminWeb::class,
            'admin.account' => \App\Http\Middleware\EnsureAdminAccount::class,
            'admin.permission' => \App\Http\Middleware\EnsureAdminPermission::class,
            'active.account' => \App\Http\Middleware\EnsureActiveAccount::class,
            'optional.impersonation.active' => \App\Http\Middleware\EnsureOptionalImpersonationSessionIsActive::class,
        ]);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('admin', 'admin/*') ? route('admin.login') : null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Authentication failures can contain SQL bindings or mail transport details.
        $exceptions->dontReportWhen(fn (Throwable $e) => request()->is('api/auth/*', 'api/profile/email*', 'api/profile/password'));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*')) {
                $handler = new \App\Exceptions\HandleApiExceptions();
                return $handler->handleError($e);
            }
        });
    })->create();
