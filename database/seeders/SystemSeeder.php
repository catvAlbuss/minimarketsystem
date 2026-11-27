<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Datos mínimos para que el sistema funcione. Seguro en cualquier entorno, incluido producción:
 * no crea cuentas con contraseñas conocidas.
 */
class SystemSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionsTableSeeder::class,
            RolesTableSeeder::class,
            SystemUserSeeder::class,
            SystemBranchSeeder::class,
            GuestCustomerSeeder::class,
        ]);

        // El usuario de sistema pertenece a la sucursal por defecto (antes quedaba sin sucursal por el orden).
        $branchId = Branch::query()->where('name', 'Sucursal General')->value('id');
        User::query()->where('email', SystemUserSeeder::EMAIL)->update(['branch_id' => $branchId]);
    }
}
