<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategoriesTableSeeder extends Seeder
{
    /**
     * 5 Categorías de productos peruanos
     */
    public const CATEGORIES = [
        [
            'name' => 'Bebidas Peruanas',
            'description' => 'Bebidas típicas del Perú: chicha, jugos, refrescos y más',
            'key' => 'bebidas',
        ],
        [
            'name' => 'Productos Andinos',
            'description' => 'Productos originarios de los Andes peruanos: quinua, kiwicha, cañihua',
            'key' => 'andinos',
        ],
        [
            'name' => 'Snacks y Golosinas',
            'description' => 'Snacks, dulces y golosinas peruanas: habas, maní, chifles',
            'key' => 'snacks',
        ],
        [
            'name' => 'Conservas y Enlatados',
            'description' => 'Conservas peruanas: ajíes, papa seca, chuño, atún',
            'key' => 'conservas',
        ],
        [
            'name' => 'Lácteos y Derivados',
            'description' => 'Productos lácteos peruanos: quesos, yogures, leches',
            'key' => 'lacteos',
        ],
    ];

    public function run(): void
    {
        // Categorías del catálogo del minimarket, compartidas por sus sucursales (ADR-010).
        foreach (self::CATEGORIES as $categoryData) {
            Category::firstOrCreate(['name' => $categoryData['name']], ['description' => $categoryData['description']]);
        }

        $this->command->info('5 categorías peruanas creadas exitosamente.');
    }
}
