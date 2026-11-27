<?php

namespace Database\Seeders;

use App\Actions\Tenancy\CreateTenant;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Producción: solo roles y permisos globales; cada minimarket se crea con `php artisan tenants:create`.
     * Local/testing: dos minimarkets demo con marcas y catálogos distintos, para probar el aislamiento.
     */
    public function run(): void
    {
        setPermissionsTeamId(null);
        $this->call([PermissionsTableSeeder::class, RolesTableSeeder::class, PlansSeeder::class]);

        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $demos = [
            // localhost apunta a la primera tienda para entrar sin subdominio en desarrollo.
            ['bodega-demo', 'Bodega Demo', ['localhost']],
            ['market-norte', 'Market Norte', []],
        ];

        foreach ($demos as [$slug, $name, $domains]) {
            $tenant = Tenant::query()->where('slug', $slug)->first()
                ?? app(CreateTenant::class)->handle($slug, $name, $domains);

            app(TenantContext::class)->run($tenant, fn () => $this->call(DemoSeeder::class));
        }

        // Empresa con 3 sedes, 21 días de operación y todo lo necesario para recorrer cada vista.
        if (app()->environment('local')) {
            $this->call(MultisedeDemoSeeder::class);
        }
    }
}
