<?php

use App\Http\Middleware\EnsureBranchAssigned;
use App\Http\Middleware\EnsureImpersonationReadOnly;
use App\Http\Middleware\EnsureSessionMatchesTenant;
use App\Http\Middleware\EnsureSubscriptionAllowsWrites;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveTenantFromHost;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Invitados y autenticados van al login/panel de su ámbito: plataforma o tienda.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->getHost() === config('tenancy.platform_host')
            ? route('platform.login') : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->getHost() === config('tenancy.platform_host')
            ? route('platform.dashboard') : route('dashboard'));

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'branch.assigned' => EnsureBranchAssigned::class,
        ]);

        // El minimarket se resuelve por el host antes que la sesión y la autenticación (RLS activo).
        $middleware->web(prepend: [ResolveTenantFromHost::class, EnsureSubscriptionAllowsWrites::class]);
        $middleware->web(append: [EnsureImpersonationReadOnly::class]);
        $middleware->api(prepend: [ResolveTenantFromHost::class, EnsureSubscriptionAllowsWrites::class]);

        $middleware->web(append: [
            EnsureSessionMatchesTenant::class,
            EnsureUserIsActive::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
