<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Tenancy\CreateTenant;
use App\Billing\SubscriptionService;
use App\Documents\IncludedLookupProvider;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ImpersonationController;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\Products;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Database\Seeders\SystemUserSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Panel de plataforma: minimarkets, sus suscripciones, pagos y dominios.
 *
 * Las métricas de cada tienda se consultan DENTRO de su contexto (RLS), no con una conexión que omite
 * RLS: ni un error en el panel puede mezclar datos de dos tiendas.
 */
class TenantController extends Controller
{
    private const TIMEZONE = 'America/Lima';

    public function __construct(private readonly TenantContext $context)
    {
        //
    }

    public function index(Request $request): Response
    {
        $showDeleted = $request->boolean('deleted');
        $tenants = Tenant::query()
            ->when($showDeleted, fn ($query) => $query->onlyTrashed())
            ->with(['domains', 'subscription.plan:id,name'])
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $tenants->getCollection()->transform(fn (Tenant $tenant) => [
            'id' => $tenant->id,
            'slug' => $tenant->slug,
            'name' => $tenant->name,
            'status' => $tenant->status,
            'domain' => $tenant->domains->firstWhere('is_primary', true)?->domain,
            'subscription' => $tenant->subscription?->only(['status', 'current_period_end', 'grace_ends_at']) + ['plan' => $tenant->subscription?->plan?->name],
            'metrics' => $this->metrics($tenant),
        ]);

        return Inertia::render('platform/Tenants', [
            'tenants' => $tenants,
            'showDeleted' => $showDeleted,
            'deletedCount' => Tenant::onlyTrashed()->count(),
            'plans' => Plan::query()->where('is_active', true)->orderBy('price_cents')->get(['id', 'code', 'name', 'price_cents']),
        ]);
    }

    public function store(Request $request, CreateTenant $createTenant): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9-]+$/', Rule::unique('tenants', 'slug'), Rule::notIn(config('tenancy.reserved_slugs'))],
            'plan_id' => ['required', Rule::exists('plans', 'id')->where('is_active', true)],
            'owner_name' => ['required', 'string', 'max:100'],
            'owner_email' => ['required', 'email', 'max:255'],
            'owner_password' => ['required', 'string', Password::defaults()],
        ], ['slug.regex' => 'Usa solo minúsculas, números y guiones.']);

        try {
            $tenant = $createTenant->handle($data['slug'], $data['name'], [], [
                'name' => $data['owner_name'], 'email' => $data['owner_email'], 'password' => $data['owner_password'],
            ], Plan::query()->findOrFail($data['plan_id']));
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['slug' => $exception->getMessage()]);
        }

        return to_route('platform.tenants.show', $tenant)->with('success', "Minimarket «{$tenant->name}» creado con su prueba gratuita.");
    }

    public function show(Tenant $tenant): Response
    {
        $tenant->load(['domains', 'subscription.plan', 'subscription.payments.recorder:id,name']);
        $audit = PlatformAuditLog::query()->with('admin:id,name')->where('tenant_id', $tenant->id)->latest('id')->limit(20)->get();

        return Inertia::render('platform/TenantShow', [
            'tenant' => [
                ...$tenant->only(['id', 'slug', 'name', 'status', 'created_at']),
                'domains' => $tenant->domains->map->only(['id', 'domain', 'is_primary'])->values(),
                'subscription' => $tenant->subscription,
                'metrics' => $this->metrics($tenant),
            ],
            'audit' => $audit->map(fn (PlatformAuditLog $log) => ['action' => $log->action, 'admin' => $log->admin?->name, 'ip' => $log->ip, 'created_at' => $log->created_at])->values(),
            'plans' => Plan::query()->where('is_active', true)->orderBy('price_cents')->get(['id', 'code', 'name', 'price_cents', 'limits']),
        ]);
    }

    /** Nombre de la tienda y, si se indica, hasta cuándo puede operar sin registrar un pago. */
    public function update(Request $request, Tenant $tenant, SubscriptionService $subscriptions): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:100'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'name.required' => 'Escribe el nombre de la tienda.',
            'name.min' => 'El nombre debe tener al menos 3 letras.',
        ]);

        // El día completo en hora de Perú. Solo cuenta si cambió: guardar el nombre no toca la suscripción.
        $subscription = $tenant->subscription;
        $until = isset($data['valid_until']) ? Carbon::parse($data['valid_until'], self::TIMEZONE)->endOfDay() : null;
        $extends = $subscription !== null && $until !== null
            && $until->toDateString() !== $subscription->current_period_end->timezone(self::TIMEZONE)->toDateString();
        if ($extends && $until->isPast()) {
            throw ValidationException::withMessages(['valid_until' => 'Elige una fecha desde hoy en adelante. Para cortar el servicio, suspende la tienda.']);
        }

        $before = ['name' => $tenant->name, 'valid_until' => $subscription?->current_period_end->timezone(self::TIMEZONE)->toDateString()];
        DB::transaction(function () use ($request, $tenant, $subscriptions, $subscription, $data, $until, $extends, $before): void {
            $tenant->update(['name' => $data['name']]);
            if ($extends) {
                $subscriptions->extendUntil($subscription, $until->utc());
            }
            PlatformAuditLog::record($request->user('platform'), 'tenant.update', $tenant, context: ['before' => $before]);
        });

        return back()->with('success', 'Cambios guardados.');
    }

    /** La archiva: su dominio deja de responder, pero sus ventas, productos y usuarios se conservan. */
    public function destroy(Request $request, Tenant $tenant): RedirectResponse
    {
        DB::transaction(function () use ($request, $tenant): void {
            $tenant->delete();
            PlatformAuditLog::record($request->user('platform'), 'tenant.delete', $tenant);
        });

        return to_route('platform.dashboard')->with('success', "«{$tenant->name}» se eliminó. Puedes recuperarla desde «Eliminadas».");
    }

    public function restore(Request $request, Tenant $tenant): RedirectResponse
    {
        DB::transaction(function () use ($request, $tenant): void {
            $tenant->restore();
            PlatformAuditLog::record($request->user('platform'), 'tenant.restore', $tenant);
        });

        return to_route('platform.tenants.show', $tenant)->with('success', "«{$tenant->name}» se recuperó con todos sus datos.");
    }

    public function updateStatus(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in([Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED])]]);
        $tenant->update($data);
        PlatformAuditLog::record($request->user('platform'), $data['status'] === Tenant::STATUS_ACTIVE ? 'tenant.activate' : 'tenant.suspend', $tenant);

        return back()->with('success', $data['status'] === Tenant::STATUS_ACTIVE ? 'Tienda reactivada.' : 'Tienda suspendida: su dominio responde "suspendida".');
    }

    public function addDomain(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:255', 'regex:/^(?!-)[a-z0-9-]+(\.[a-z0-9-]+)+$/i', Rule::unique('tenant_domains', 'domain')],
        ], ['domain.regex' => 'Escribe un dominio válido, por ejemplo bodegarosita.pe.']);

        $tenant->domains()->create(['domain' => $data['domain'], 'is_primary' => false]);

        return back()->with('success', 'Dominio agregado. Debe apuntar por DNS al servidor de Hyper.');
    }

    public function changePlan(Request $request, Tenant $tenant, SubscriptionService $subscriptions): RedirectResponse
    {
        $data = $request->validate(['plan_id' => ['required', Rule::exists('plans', 'id')->where('is_active', true)]]);
        $subscriptions->changePlan($tenant->subscription()->firstOrFail(), Plan::query()->findOrFail($data['plan_id']));

        return back()->with('success', 'Plan actualizado.');
    }

    public function recordPayment(Request $request, Tenant $tenant, SubscriptionService $subscriptions): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'method' => ['required', Rule::in(['yape', 'plin', 'transfer', 'card', 'cash'])],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        $payment = $subscriptions->recordPayment(
            $tenant->subscription()->firstOrFail(),
            (int) round($data['amount'] * 100),
            $data['method'],
            $data['reference'] ?? null,
            $request->user('platform'),
        );

        return back()->with('success', 'Pago registrado. Suscripción vigente hasta el '.$payment->period_end->format('d/m/Y').'.');
    }

    /**
     * "Entrar como" el dueño de la tienda para dar soporte: token de un solo uso, 60 s de vigencia,
     * sesión en solo lectura del lado de la tienda. Queda auditado.
     */
    public function impersonate(Request $request, Tenant $tenant): HttpResponse
    {
        $owner = $this->context->run($tenant, fn () => User::role('root')->where('state', 'active')->orderBy('id')->first());

        if ($owner === null) {
            return back()->with('error', 'La tienda no tiene un dueño activo para entrar como él.');
        }

        $token = Str::random(64);
        Cache::put(ImpersonationController::cacheKey($token), [
            'tenant_id' => $tenant->id, 'user_id' => $owner->id,
            'admin_id' => $request->user('platform')->id, 'admin_name' => $request->user('platform')->name,
        ], now()->addSeconds(60));

        PlatformAuditLog::record($request->user('platform'), 'impersonate.start', $tenant, $owner->id);

        $domain = $tenant->domains()->where('is_primary', true)->value('domain');
        $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

        return Inertia::location($request->getScheme()."://{$domain}{$port}/impersonate/{$token}");
    }

    /** @return array{users: int, branches: int, products: int, sales_30d: int, revenue_30d: float} */
    private function metrics(Tenant $tenant): array
    {
        return $this->context->run($tenant, function (): array {
            $since = now()->subDays(30);

            return [
                'users' => User::query()->where('email', '!=', SystemUserSeeder::EMAIL)->count(),
                'branches' => Branch::query()->count(),
                'products' => Products::query()->count(),
                'sales_30d' => Sale::query()->where('created_at', '>=', $since)->whereNotIn('status', ['rejected', 'expired'])->count(),
                'revenue_30d' => round((float) Sale::query()->where('created_at', '>=', $since)->whereNotIn('status', ['rejected', 'expired'])->sum('total'), 2),
                // Consultas DNI del mes con la cuenta de Hyper (las que cuestan a la plataforma).
                'dni_lookups_month' => IncludedLookupProvider::usedThisMonth(),
            ];
        });
    }
}
