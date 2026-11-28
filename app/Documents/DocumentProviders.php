<?php

namespace App\Documents;

use App\Billing\Entitlements;
use App\Models\DocumentLookupSetting;

/**
 * Proveedor de consultas del minimarket actual (docs/11 §3). Fuera de producción, DOCUMENTS_DRIVER=fake
 * lo simula para todos. CATALOG son las cuentas propias opcionales que una tienda puede conectar.
 */
final class DocumentProviders
{
    /** @var array<string, array{label: string, free_monthly: int, signup_url: string, plans: string}> */
    public const CATALOG = [
        'apisperu' => [
            'label' => 'APIsPERU',
            'free_monthly' => 1000,
            'signup_url' => 'https://apisperu.com/servicios/dniruc',
            'plans' => 'Gratis: 1000 consultas al mes. Premium: S/ 30 al mes sin límite (+IGV).',
        ],
        'jsonpe' => [
            'label' => 'json.pe',
            'free_monthly' => 100,
            'signup_url' => 'https://app.json.pe',
            'plans' => 'Gratis: 100 consultas cada 30 días. Básico: S/ 15 al mes por 20 000 (+IGV).',
        ],
    ];

    public static function make(string $provider, string $token): DocumentProvider
    {
        return match ($provider) {
            'jsonpe' => new JsonPeProvider($token, (string) config('services.jsonpe.base_url')),
            'apisperu' => new ApisPeruProvider($token, (string) config('services.apisperu.base_url')),
            default => new UnconfiguredProvider,
        };
    }

    /**
     * Orden: 1) la cuenta propia que conectó la tienda (sin tope de Hyper); 2) las consultas incluidas en
     * su plan con la cuenta de Hyper en APIsPERU; 3) ninguna (registro manual).
     */
    public static function forCurrentTenant(): DocumentProvider
    {
        if (config('services.documents_driver') === 'fake' && ! app()->isProduction()) {
            return new FakeProvider;
        }

        $setting = DocumentLookupSetting::query()->first();
        if ($setting !== null && $setting->enabled && filled($setting->token)) {
            return self::make($setting->provider, $setting->token);
        }

        $quota = app(Entitlements::class)->monthlyQuota('dni_lookups');
        $platformToken = config('services.apisperu.token');
        if ($quota !== 0 && filled($platformToken)) {
            return new IncludedLookupProvider(self::make('apisperu', $platformToken), $quota);
        }

        return new UnconfiguredProvider;
    }
}
