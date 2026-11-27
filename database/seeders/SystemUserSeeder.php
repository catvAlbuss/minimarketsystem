<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Usuario técnico al que se atribuyen las ventas del storefront (StorefrontController::systemCashier).
 *
 * Nunca inicia sesión: contraseña aleatoria que nadie conoce (se rota en cada ejecución), estado
 * "inactive" (FortifyServiceProvider rechaza el login) y sin roles de Spatie, así que no tiene permisos.
 */
class SystemUserSeeder extends Seeder
{
    public const EMAIL = 'systemcashier@minimarket.local';

    public function run(): void
    {
        $user = User::updateOrCreate(
            ['email' => self::EMAIL],
            [
                'name' => 'Sistema',
                'lastname' => 'Tienda online',
                'dni' => '99999999',
                'phone' => '900000000',
                'address' => 'Sistema',
                'password' => Str::random(64),
                'children' => '0',
                'affiliate' => 'AFP',
                'insured' => 'EsSalud',
                'work_modality' => 'fullTime',
                'entry_date' => now(),
                'retention' => 'no',
                'entry_to_payroll' => 'no',
                'role' => 'cashier',
                'state' => 'inactive',
            ]
        );

        $user->syncRoles([]);
    }
}
