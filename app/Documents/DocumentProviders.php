<?php

namespace App\Documents;

use App\Models\DocumentLookupSetting;

/**
 * Proveedor de consultas del minimarket actual: el que conectó en Ajustes con su propio token. Fuera de
 * producción, DOCUMENTS_DRIVER=fake lo simula para todos.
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

    public static function forCurrentTenant(): DocumentProvider
    {
        if (config('services.documents_driver') === 'fake' && ! app()->isProduction()) {
            return new FakeProvider;
        }

        $setting = DocumentLookupSetting::query()->first();

        return $setting !== null && $setting->enabled && filled($setting->token)
            ? self::make($setting->provider, $setting->token)
            : new UnconfiguredProvider;
    }
}
