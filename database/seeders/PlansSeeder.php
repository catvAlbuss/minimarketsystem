<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Planes comerciales (docs/09-planes-y-monetizacion.md). Precios: HIPÓTESIS a validar con bodegueros.
 * Anual = 10 meses (2 meses gratis). Seguro en producción: solo crea/actualiza el catálogo de planes.
 * `dni_lookups`: consultas DNI al mes incluidas con la cuenta de Hyper en APIsPERU (docs/11 §3); el RUC
 * no gasta (padrón de SUNAT).
 */
class PlansSeeder extends Seeder
{
    public const PLANS = [
        'individual' => ['Individual', 4900, ['branches' => 1, 'users' => 2, 'dni_lookups' => 100], ['storefront' => true, 'delivery' => false, 'custom_domain' => false, 'marketplace' => true, 'reports' => false, 'transfers' => false]],
        'negocio' => ['Negocio', 8900, ['branches' => 1, 'users' => 5, 'dni_lookups' => 300], ['storefront' => true, 'delivery' => true, 'custom_domain' => false, 'marketplace' => true, 'reports' => true, 'transfers' => false]],
        'multisede' => ['Multisede', 17900, ['branches' => 5, 'users' => 15, 'dni_lookups' => 1000], ['storefront' => true, 'delivery' => true, 'custom_domain' => true, 'marketplace' => true, 'reports' => true, 'transfers' => true]],
        'empresarial' => ['Empresarial', 39900, ['branches' => null, 'users' => null, 'dni_lookups' => 3000], ['storefront' => true, 'delivery' => true, 'custom_domain' => true, 'marketplace' => true, 'reports' => true, 'transfers' => true]],
    ];

    public function run(): void
    {
        foreach (self::PLANS as $code => [$name, $monthlyCents, $limits, $features]) {
            foreach (['monthly' => [$monthlyCents, 'mensual'], 'annual' => [$monthlyCents * 10, 'anual']] as $cycle => [$price, $suffix]) {
                Plan::query()->updateOrCreate(['code' => "{$code}-{$suffix}"], [
                    'name' => "{$name} ({$suffix})",
                    'billing_cycle' => $cycle,
                    'price_cents' => $price,
                    'currency' => 'PEN',
                    'limits' => $limits,
                    'features' => $features,
                    'is_public' => true,
                    'is_active' => true,
                ]);
            }
        }
    }
}
