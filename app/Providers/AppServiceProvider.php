<?php

namespace App\Providers;

use App\Rules\Turnstile;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });

        // Pedidos online: cada pedido reserva stock, así que el ritmo permitido es bajo (S-H12).
        RateLimiter::for('storefront-checkout', fn (Request $request) => [
            Limit::perMinute(config('storefront.rate_limit.per_minute'))->by('checkout:min:'.$request->ip()),
            Limit::perHour(config('storefront.rate_limit.per_hour'))->by('checkout:hour:'.$request->ip()),
        ]);

        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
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
