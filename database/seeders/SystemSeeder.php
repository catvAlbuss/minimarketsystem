<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Category;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Datos mínimos para que funcione el minimarket del contexto actual. Seguro en cualquier entorno,
 * incluido producción: no crea cuentas con contraseñas conocidas.
 *
 * - Roles y permisos: GLOBALES (Spatie en modo teams, sin tenant): se crean fuera del tenant.
 * - Sucursal por defecto, usuario técnico del storefront y cliente invitado: del tenant actual.
 */
class SystemSeeder extends Seeder
{
    public function run(): void
    {
        $tenantId = getPermissionsTeamId();
        setPermissionsTeamId(null);
        $this->call([PermissionsTableSeeder::class, RolesTableSeeder::class, PlansSeeder::class]);
        setPermissionsTeamId($tenantId);

        app(TenantContext::class)->getOrFail();

        $this->call([
            SystemUserSeeder::class,
            SystemBranchSeeder::class,
            GuestCustomerSeeder::class,
        ]);

        // Categoría por defecto: un minimarket nuevo puede crear su primer producto sin pasar por Categorías.
        Category::general();

        // El usuario de sistema pertenece a la sucursal por defecto.
        $branchId = Branch::query()->where('name', 'Sucursal General')->value('id');
        User::query()->where('email', SystemUserSeeder::EMAIL)->update(['branch_id' => $branchId]);
    }
}
