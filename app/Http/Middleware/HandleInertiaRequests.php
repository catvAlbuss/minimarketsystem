<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantContext;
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

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // Minimarket de este dominio (la marca completa llega con la Fase 5).
            'tenant' => ($tenant = app(TenantContext::class)->get()) ? $tenant->only(['slug', 'name']) : null,
            'auth' => [
                // Lista blanca: este bloque viaja en CADA página (HTML incluido). Antes se enviaba
                // $user->toArray() con DNI, dirección y datos de planilla (S-L2).
                'user' => $user ? [
                    ...$user->only(['id', 'name', 'lastname', 'email', 'email_verified_at', 'branch_id', 'role']),
                    'avatar' => null,
                    'permissions' => $user->getPermissionNames()->values()->all(),
                    'roles' => $user->getRoleNames()->values()->all(),
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
