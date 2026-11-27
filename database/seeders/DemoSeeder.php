<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Datos de demostración: usuarios por rol con contraseña "password", catálogo y ventas de prueba.
 * Solo en local y testing: estas cuentas jamás deben existir en un servidor accesible.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DemoSeeder solo se ejecuta en local o testing: crea cuentas con contraseña conocida.');
        }

        $this->call([
            UsersTableSeeder::class,
            CategoriesTableSeeder::class,
            ProductsTableSeeder::class,
            SalesTableSeeder::class,
        ]);
    }
}
