<?php

namespace Database\Seeders;

use App\Models\Branch;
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
        $firstBranch = Branch::first();
        
        if (!$firstBranch) {
            $this->command->error('No hay sucursales disponibles. Ejecuta primero el seeder de branches.');
            return;
        }

        foreach (self::CATEGORIES as $categoryData) {
            Category::firstOrCreate(
                ['name' => $categoryData['name'], 'id_branches' => $firstBranch->id],
                [
                    'description' => $categoryData['description'],
                    'id_branches' => $firstBranch->id,
                ]
            );
        }

        $this->command->info('5 categorías peruanas creadas exitosamente.');
    }
}
