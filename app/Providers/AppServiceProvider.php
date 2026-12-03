<?php

namespace App\Providers;

use App\Documents\DocumentProvider;
use App\Documents\DocumentProviders;
use App\Models\Tenant;
use App\Payments\CulqiGateway;
use App\Payments\FakeGateway;
use App\Payments\PaymentGateway;
use App\Rules\Turnstile;
use App\Tenancy\RowLevelSecurity;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Una instancia por petición/job; cada cambio se refleja en la sesión de PostgreSQL (RLS).
        $this->app->scoped(TenantContext::class, fn (): TenantContext => new TenantContext(
            function (?int $tenantId): void {
                DB::select('SELECT set_config(?, ?, false)', [RowLevelSecurity::SETTING, (string) $tenantId]);
            },
        ));

        // Consultas de DNI/RUC con la cuenta del minimarket; la simulada solo fuera de producción (docs/11 §3).
        $this->app->bind(DocumentProvider::class, fn (): DocumentProvider => DocumentProviders::forCurrentTenant());

        // Pasarela de pago: la simulada solo fuera de producción (docs/14).
        $this->app->bind(PaymentGateway::class, fn (): PaymentGateway => config('services.payments_driver') === 'fake' && ! $this->app->isProduction()
            ? new FakeGateway
            : new CulqiGateway);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('tenancy.trusted_proxies') !== []) {
            TrustProxies::at(config('tenancy.trusted_proxies'));
        }
        // Sin X-Forwarded-Host: el minimarket se resuelve por el host y ese encabezado permitiría falsificarlo.
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT);

        // Cupos por minimarket e IP: el tráfico de una tienda no agota el de otra.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($this->tenantKey().'|'.$request->ip()));

        // Registro de minimarkets: pocas altas por IP (cada una crea una tienda, su dueño y su prueba).
        RateLimiter::for('signup', fn (Request $request) => [
            Limit::perHour(3)->by('signup:'.$request->ip()),
        ]);

        // Pedidos online: cada pedido reserva stock, así que el ritmo permitido es bajo (S-H12).
        RateLimiter::for('storefront-checkout', fn (Request $request) => [
            Limit::perMinute(config('storefront.rate_limit.per_minute'))->by('checkout:min:'.$this->tenantKey().'|'.$request->ip()),
            Limit::perHour(config('storefront.rate_limit.per_hour'))->by('checkout:hour:'.$this->tenantKey().'|'.$request->ip()),
        ]);

        // Conteo de inventario: una pistola lee como mucho ~2 códigos por segundo.
        RateLimiter::for('inventory-scan', fn (Request $request) => Limit::perMinute(240)->by('scan:'.$request->user()?->id));

        // Consultas de DNI/RUC: cada DNI cuesta un crédito de json.pe; tope por persona y por minimarket al día.
        RateLimiter::for('document-lookup', fn (Request $request) => [
            Limit::perMinute(20)->by('lookup:min:'.$request->user()?->id),
            Limit::perDay(500)->by('lookup:day:'.$this->tenantKey()),
        ]);

        // RUC en la tienda online: solo el padrón local (sin costo), con un ritmo de persona escribiendo.
        RateLimiter::for('storefront-ruc', fn (Request $request) => Limit::perMinute(15)->by('ruc:'.$this->tenantKey().'|'.$request->ip()));

        $this->configureDefaults();
        $this->configureTenancy();
    }

    /**
     * Jobs con tenant: al encolar se guarda el tenant actual en el payload y el worker lo restaura antes
     * de ejecutar el job. Los workers y Octane reutilizan la conexión: el tenant se limpia antes y después
     * de cada job y al terminar cada petición, para que nunca pase a la siguiente unidad de trabajo.
     */
    protected function configureTenancy(): void
    {
        Queue::createPayloadUsing(fn (): array => ['tenant_id' => $this->app->make(TenantContext::class)->id()]);

        Queue::before(function (JobProcessing $event): void {
            if ($event->connectionName === 'sync') {
                return; // corre dentro de la petición: su tenant ya está fijado
            }

            $context = $this->app->make(TenantContext::class);
            $context->clear();

            $tenantId = $event->job->payload()['tenant_id'] ?? null;
            if ($tenantId !== null && ($tenant = Tenant::query()->find($tenantId)) !== null) {
                $context->set($tenant);
            }
        });

        $clear = function (JobProcessed|JobFailed $event): void {
            if ($event->connectionName !== 'sync') {
                $this->app->make(TenantContext::class)->clear();
            }
        };
        Queue::after($clear);
        Queue::failing($clear);

        // En los tests la misma aplicación atiende varias peticiones y el test sigue usando su tenant.
        if (! $this->app->runningUnitTests()) {
            $this->app->terminating(function (): void {
                $context = $this->app->make(TenantContext::class);
                if ($context->has()) {
                    $context->clear();
                }
            });
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    private function tenantKey(): string
    {
        return 't'.($this->app->make(TenantContext::class)->id() ?? 0);
    }

    protected function configureDefaults(): void
    {
        // Cada minimarket es un host: una cookie de sesión con Domain se compartiría entre tiendas.
        if (app()->isProduction() && (config('session.domain') || ! config('session.secure'))) {
            throw new \RuntimeException('En producción la cookie de sesión debe ser Secure y sin SESSION_DOMAIN.');
        }

        // Con APP_DEBUG=true cualquier error muestra trazas, SQL y datos de la petición (S-C2).
        if (app()->isProduction() && config('app.debug')) {
            throw new \RuntimeException('APP_DEBUG debe ser false en producción.');
        }

        // El checkout público en producción sin CAPTCHA permite apartar stock con scripts (A1).
        if (app()->isProduction() && config('storefront.require_captcha_in_production') && ! Turnstile::enabled()) {
            throw new \RuntimeException('Configura TURNSTILE_SITE_KEY y TURNSTILE_SECRET_KEY, o STOREFRONT_REQUIRE_CAPTCHA=false de forma explícita.');
        }

        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null
        );
    }
}
