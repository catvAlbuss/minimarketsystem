<?php

namespace App\Http\Controllers\Signup;

use App\Actions\Tenancy\CreateTenant;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Tenant;
use App\Notifications\TenantWelcome;
use App\Rules\Turnstile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Registro self-service de minimarkets en negocios.{dominio} (Fase 3.2): el negocio crea su tienda,
 * su cuenta de dueño y elige un plan; empieza con la prueba gratuita.
 */
class RegisterTenantController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('signup/Register', [
            'plans' => Plan::query()->where('is_public', true)->where('is_active', true)->where('billing_cycle', 'monthly')
                ->orderBy('price_cents')->get(['id', 'code', 'name', 'price_cents', 'limits', 'features']),
            'baseDomain' => config('tenancy.base_domain'),
            'trialDays' => config('tenancy.trial_days'),
            'turnstileSiteKey' => config('services.turnstile.site_key'),
        ]);
    }

    /** Disponibilidad del subdominio mientras se escribe. */
    public function checkSlug(Request $request): JsonResponse
    {
        $slug = Str::slug((string) $request->query('slug'));

        return response()->json([
            'slug' => $slug,
            'available' => $slug !== '' && strlen($slug) >= 3
                && ! in_array($slug, config('tenancy.reserved_slugs'), true)
                && ! Tenant::query()->where('slug', $slug)->exists(),
        ]);
    }

    public function store(Request $request, CreateTenant $createTenant): RedirectResponse|HttpResponse
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'min:3', 'max:100'],
            'slug' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('tenants', 'slug'), Rule::notIn(config('tenancy.reserved_slugs'))],
            'plan_id' => ['required', Rule::exists('plans', 'id')->where('is_public', true)->where('is_active', true)],
            'owner_name' => ['required', 'string', 'max:100'],
            'owner_email' => ['required', 'email', 'max:255'],
            'owner_password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'terms' => ['accepted'],
            'captcha_token' => [Rule::requiredIf(Turnstile::enabled()), new Turnstile],
        ], [
            'slug.regex' => 'Usa solo minúsculas, números y guiones (por ejemplo: bodega-rosita).',
            'slug.unique' => 'Ese subdominio ya está en uso. Prueba con otro.',
            'slug.not_in' => 'Ese subdominio está reservado. Prueba con otro.',
            'terms.accepted' => 'Debes aceptar los términos del servicio.',
        ]);

        $tenant = $createTenant->handle($data['slug'], $data['business_name'], [], [
            'name' => $data['owner_name'], 'email' => $data['owner_email'], 'password' => $data['owner_password'],
        ], Plan::query()->findOrFail($data['plan_id']));

        $loginUrl = $this->tenantUrl($request, $tenant).'/login';

        Notification::route('mail', $data['owner_email'])->notify(new TenantWelcome($tenant->name, $loginUrl, $tenant->subscription->current_period_end));

        // Otro dominio: Inertia necesita una redirección externa.
        return Inertia::location($loginUrl);
    }

    private function tenantUrl(Request $request, Tenant $tenant): string
    {
        $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

        return $request->getScheme().'://'.$tenant->slug.'.'.config('tenancy.base_domain').$port;
    }
}
