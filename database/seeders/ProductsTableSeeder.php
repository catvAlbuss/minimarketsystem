<?php

namespace Database\Seeders;

use App\Inventory\StockLedger;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Products;
use App\Models\StockMovement;
use Illuminate\Database\Seeder;

class ProductsTableSeeder extends Seeder
{
    public function run(StockLedger $ledger): void
    {
        $firstBranch = Branch::first();

        if (! $firstBranch) {
            $this->command->error('No hay sucursales disponibles. Ejecuta primero el seeder de branches.');

            return;
        }

        // Obtener categorías peruanas creadas por CategoriesTableSeeder
        $categories = [
            'bebidas' => Category::where('name', 'Bebidas Peruanas')->first(),
            'andinos' => Category::where('name', 'Productos Andinos')->first(),
            'snacks' => Category::where('name', 'Snacks y Golosinas')->first(),
            'conservas' => Category::where('name', 'Conservas y Enlatados')->first(),
            'lacteos' => Category::where('name', 'Lácteos y Derivados')->first(),
        ];

        // Verificar que existan todas las categorías
        foreach ($categories as $key => $category) {
            if (! $category) {
                $this->command->error("La categoría '{$key}' no existe. Ejecuta primero CategoriesTableSeeder.");

                return;
            }
        }

        $products = [
            // ============ BEBIDAS PERUANAS ============
            ['code' => 'BEB001', 'name' => 'Inca Kola 1.5L', 'description' => 'La bebida del Perú, gaseosa sabor chicle 1.5 litros', 'unit_price' => 8.50, 'higher_price' => 9.50, 'stock' => 50, 'expiration_days' => 365, 'promotion_discount' => 5, 'category' => 'bebidas'],
            ['code' => 'BEB002', 'name' => 'Coca Cola 1.5L', 'description' => 'Gaseosa Coca Cola 1.5 litros', 'unit_price' => 8.50, 'higher_price' => 9.50, 'stock' => 45, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB003', 'name' => 'Agua San Mateo 2.5L', 'description' => 'Agua mineral San Mateo sin gas 2.5 litros', 'unit_price' => 5.50, 'higher_price' => 6.50, 'stock' => 60, 'expiration_days' => 730, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB004', 'name' => 'Agua San Luis 2.5L', 'description' => 'Agua mineral San Luis con gas 2.5 litros', 'unit_price' => 5.50, 'higher_price' => 6.50, 'stock' => 55, 'expiration_days' => 730, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB005', 'name' => 'Chicha Morada Doña Isabel 1L', 'description' => 'Chicha morada lista para servir 1 litro', 'unit_price' => 12.50, 'higher_price' => 14.00, 'stock' => 30, 'expiration_days' => 30, 'promotion_discount' => 10, 'category' => 'bebidas'],
            ['code' => 'BEB006', 'name' => 'Emoliente Natura 500ml', 'description' => 'Emoliente listo para tomar 500ml', 'unit_price' => 6.00, 'higher_price' => 7.00, 'stock' => 25, 'expiration_days' => 7, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB007', 'name' => 'Jugo Pulp Naranja 1L', 'description' => 'Jugo de naranja Pulp 1 litro', 'unit_price' => 9.50, 'higher_price' => 10.50, 'stock' => 40, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB008', 'name' => 'Jugo Pulp Piña 1L', 'description' => 'Jugo de piña Pulp 1 litro', 'unit_price' => 9.50, 'higher_price' => 10.50, 'stock' => 35, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB009', 'name' => 'Chicha de Jora Valle Sagrado 750ml', 'description' => 'Chicha de jora artesanal 750ml', 'unit_price' => 18.00, 'higher_price' => 20.00, 'stock' => 20, 'expiration_days' => 60, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB010', 'name' => 'Pisco Acholado Santiago Queirolo', 'description' => 'Pisco acholado premium 750ml', 'unit_price' => 45.00, 'higher_price' => 52.00, 'stock' => 15, 'expiration_days' => 3650, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB011', 'name' => 'Pisco Puro Quebranta Tabernero', 'description' => 'Pisco puro quebranta 750ml', 'unit_price' => 38.00, 'higher_price' => 44.00, 'stock' => 18, 'expiration_days' => 3650, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB012', 'name' => 'Cerveza Cristal 6 pack', 'description' => 'Cerveza Cristal dorada 6 latas de 355ml', 'unit_price' => 28.00, 'higher_price' => 32.00, 'stock' => 40, 'expiration_days' => 180, 'promotion_discount' => 15, 'category' => 'bebidas'],
            ['code' => 'BEB013', 'name' => 'Cerveza Pilsen Trujillo 6 pack', 'description' => 'Cerveza Pilsen Trujillo 6 latas de 355ml', 'unit_price' => 26.00, 'higher_price' => 30.00, 'stock' => 35, 'expiration_days' => 180, 'promotion_discount' => 15, 'category' => 'bebidas'],
            ['code' => 'BEB014', 'name' => 'Cerveza Cusqueña Negra 6 pack', 'description' => 'Cerveza Cusqueña negra malt 6 latas', 'unit_price' => 32.00, 'higher_price' => 36.00, 'stock' => 30, 'expiration_days' => 180, 'promotion_discount' => 10, 'category' => 'bebidas'],
            ['code' => 'BEB015', 'name' => 'Refresco Fanta Naranja 1.5L', 'description' => 'Gaseosa Fanta naranja 1.5 litros', 'unit_price' => 7.50, 'higher_price' => 8.50, 'stock' => 42, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB016', 'name' => 'Sprite 1.5L', 'description' => 'Gaseosa Sprite lima-limón 1.5 litros', 'unit_price' => 7.50, 'higher_price' => 8.50, 'stock' => 38, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB017', 'name' => 'Jugo de Cocona 500ml', 'description' => 'Jugo natural de cocona amazónica 500ml', 'unit_price' => 8.00, 'higher_price' => 9.50, 'stock' => 25, 'expiration_days' => 60, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB018', 'name' => 'Aguajina 500ml', 'description' => 'Refresco de aguaje amazónico 500ml', 'unit_price' => 9.00, 'higher_price' => 10.50, 'stock' => 20, 'expiration_days' => 60, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB019', 'name' => 'Refresco Guaraná 1L', 'description' => 'Refresco de guaraná brasileño 1 litro', 'unit_price' => 6.50, 'higher_price' => 7.50, 'stock' => 33, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'bebidas'],
            ['code' => 'BEB020', 'name' => 'Vino Borgoña Tinto 750ml', 'description' => 'Vino tinto Borgoña peruano 750ml', 'unit_price' => 22.00, 'higher_price' => 25.00, 'stock' => 28, 'expiration_days' => 730, 'promotion_discount' => 0, 'category' => 'bebidas'],

            // ============ PRODUCTOS ANDINOS ============
            ['code' => 'AND001', 'name' => 'Quinua Blanca 500g', 'description' => 'Quinua blanca premium peruana 500g', 'unit_price' => 12.50, 'higher_price' => 14.50, 'stock' => 80, 'expiration_days' => 730, 'promotion_discount' => 10, 'category' => 'andinos'],
            ['code' => 'AND002', 'name' => 'Quinua Roja 500g', 'description' => 'Quinua roja orgánica peruana 500g', 'unit_price' => 14.00, 'higher_price' => 16.00, 'stock' => 60, 'expiration_days' => 730, 'promotion_discount' => 5, 'category' => 'andinos'],
            ['code' => 'AND003', 'name' => 'Quinua Negra 500g', 'description' => 'Quinua negra andina 500g', 'unit_price' => 15.00, 'higher_price' => 17.50, 'stock' => 45, 'expiration_days' => 730, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND004', 'name' => 'Kiwicha 400g', 'description' => 'Kiwicha (amaranto) peruana 400g', 'unit_price' => 9.50, 'higher_price' => 11.00, 'stock' => 50, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND005', 'name' => 'Cañihua 400g', 'description' => 'Cañihua andina peruana 400g', 'unit_price' => 10.50, 'higher_price' => 12.00, 'stock' => 40, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND006', 'name' => 'Maca en Polvo 200g', 'description' => 'Maca andina en polvo 200g', 'unit_price' => 18.00, 'higher_price' => 22.00, 'stock' => 35, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND007', 'name' => 'Maca Gelatinizada 300g', 'description' => 'Maca gelatinizada premium 300g', 'unit_price' => 25.00, 'higher_price' => 30.00, 'stock' => 30, 'expiration_days' => 730, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND008', 'name' => 'Cacao Nibs 250g', 'description' => 'Nibs de cacao orgánico 250g', 'unit_price' => 22.00, 'higher_price' => 26.00, 'stock' => 28, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND009', 'name' => 'Cacao en Polvo 300g', 'description' => 'Cacao en polvo orgánico 300g', 'unit_price' => 28.00, 'higher_price' => 32.00, 'stock' => 32, 'expiration_days' => 365, 'promotion_discount' => 5, 'category' => 'andinos'],
            ['code' => 'AND010', 'name' => 'Mashua Deshidratada 250g', 'description' => 'Mashua andina deshidratada 250g', 'unit_price' => 16.50, 'higher_price' => 19.00, 'stock' => 25, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND011', 'name' => 'Olluco Deshidratado 300g', 'description' => 'Olluco andino deshidratado 300g', 'unit_price' => 14.00, 'higher_price' => 16.50, 'stock' => 30, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND012', 'name' => 'Chuño Blanco 500g', 'description' => 'Chuño blanco deshidratado 500g', 'unit_price' => 11.00, 'higher_price' => 13.00, 'stock' => 40, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND013', 'name' => 'Chuño Negro 500g', 'description' => 'Chuño negro deshidratado 500g', 'unit_price' => 12.00, 'higher_price' => 14.50, 'stock' => 35, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND014', 'name' => 'Papa Seca Blanca 500g', 'description' => 'Papa seca blanca peruana 500g', 'unit_price' => 13.50, 'higher_price' => 15.50, 'stock' => 50, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND015', 'name' => 'Papa Seca Amarilla 500g', 'description' => 'Papa seca amarilla peruana 500g', 'unit_price' => 14.50, 'higher_price' => 16.50, 'stock' => 45, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND016', 'name' => 'Moraya Blanca 400g', 'description' => 'Moraya de papa blanca 400g', 'unit_price' => 10.00, 'higher_price' => 12.00, 'stock' => 38, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND017', 'name' => 'Sacha Inchi Tostado 250g', 'description' => 'Sacha inchi tostado salado 250g', 'unit_price' => 20.00, 'higher_price' => 24.00, 'stock' => 28, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND018', 'name' => 'Sacha Inchi en Polvo 200g', 'description' => 'Harina de sacha inchi 200g', 'unit_price' => 35.00, 'higher_price' => 40.00, 'stock' => 22, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND019', 'name' => 'Camu Camu en Polvo 100g', 'description' => 'Camu camu orgánico en polvo 100g', 'unit_price' => 28.00, 'higher_price' => 32.00, 'stock' => 30, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'andinos'],
            ['code' => 'AND020', 'name' => 'Uña de Gato 100g', 'description' => 'Uña de gato peruana 100g', 'unit_price' => 32.00, 'higher_price' => 38.00, 'stock' => 25, 'expiration_days' => 730, 'promotion_discount' => 0, 'category' => 'andinos'],

            // ============ SNACKS Y GOLOSINAS ============
            ['code' => 'SNA001', 'name' => 'Habas Fritas San Jorge 200g', 'description' => 'Habas fritas con sal San Jorge 200g', 'unit_price' => 6.50, 'higher_price' => 7.50, 'stock' => 60, 'expiration_days' => 120, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA002', 'name' => 'Habas Saladas Piscis 180g', 'description' => 'Habas fritas saladas Piscis 180g', 'unit_price' => 5.80, 'higher_price' => 6.80, 'stock' => 55, 'expiration_days' => 120, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA003', 'name' => 'Maní Salado Taki 150g', 'description' => 'Maní japonés salado Taki 150g', 'unit_price' => 5.50, 'higher_price' => 6.50, 'stock' => 50, 'expiration_days' => 90, 'promotion_discount' => 10, 'category' => 'snacks'],
            ['code' => 'SNA004', 'name' => 'Maní con Chocolate Ola 200g', 'description' => 'Maní confitado con chocolate Ola 200g', 'unit_price' => 12.00, 'higher_price' => 14.00, 'stock' => 45, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA005', 'name' => 'Chifles San Jorge 200g', 'description' => 'Chifles de plátano frito San Jorge 200g', 'unit_price' => 7.00, 'higher_price' => 8.00, 'stock' => 70, 'expiration_days' => 60, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA006', 'name' => 'Chifles con Sal Taki 180g', 'description' => 'Chifles de plátano con sal Taki 180g', 'unit_price' => 6.50, 'higher_price' => 7.50, 'stock' => 65, 'expiration_days' => 60, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA007', 'name' => "Papitas Fritas Lay's 140g", 'description' => "Papitas fritas Lay's clásicas 140g", 'unit_price' => 6.00, 'higher_price' => 7.00, 'stock' => 80, 'expiration_days' => 90, 'promotion_discount' => 15, 'category' => 'snacks'],
            ['code' => 'SNA008', 'name' => 'Papitas Picantes Sabritas 140g', 'description' => 'Papitas fritas picantes Sabritas 140g', 'unit_price' => 5.80, 'higher_price' => 6.80, 'stock' => 75, 'expiration_days' => 90, 'promotion_discount' => 15, 'category' => 'snacks'],
            ['code' => 'SNA009', 'name' => 'Dulce de Chirimoya 300g', 'description' => 'Dulce de chirimoya tradicional 300g', 'unit_price' => 18.00, 'higher_price' => 21.00, 'stock' => 30, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA010', 'name' => 'Dulce de Membrillo 250g', 'description' => 'Dulce de membrillo casero 250g', 'unit_price' => 15.00, 'higher_price' => 17.50, 'stock' => 35, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA011', 'name' => 'Dulce de Tomate 250g', 'description' => 'Dulce de tomate de árbol 250g', 'unit_price' => 14.50, 'higher_price' => 16.50, 'stock' => 32, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA012', 'name' => 'Turrón Doña Pepa 300g', 'description' => 'Turrón de Doña Pepa tradicional 300g', 'unit_price' => 16.00, 'higher_price' => 18.50, 'stock' => 40, 'expiration_days' => 120, 'promotion_discount' => 10, 'category' => 'snacks'],
            ['code' => 'SNA013', 'name' => 'Turrón de Chocolate 250g', 'description' => 'Turrón cubierto de chocolate 250g', 'unit_price' => 18.50, 'higher_price' => 21.50, 'stock' => 35, 'expiration_days' => 120, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA014', 'name' => 'Chocotejas de Lúcuma 6 unidades', 'description' => 'Chocotejas rellenas de lúcuma 6 unidades', 'unit_price' => 14.00, 'higher_price' => 16.50, 'stock' => 45, 'expiration_days' => 90, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA015', 'name' => 'Chocotejas de Guindón 6 unidades', 'description' => 'Chocotejas rellenas de guindón 6 unidades', 'unit_price' => 14.00, 'higher_price' => 16.50, 'stock' => 40, 'expiration_days' => 90, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA016', 'name' => 'Tejas de Ica 6 unidades', 'description' => 'Tejas de Ica rellenas de pecanas 6 unidades', 'unit_price' => 22.00, 'higher_price' => 25.00, 'stock' => 28, 'expiration_days' => 90, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA017', 'name' => 'Alfajores de Maicena 6 unidades', 'description' => 'Alfajores de maicena rellenos de manjar 6 unidades', 'unit_price' => 19.50, 'higher_price' => 22.50, 'stock' => 42, 'expiration_days' => 60, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA018', 'name' => 'King Kong de Manjar 500g', 'description' => 'King Kong lambayecano de manjar 500g', 'unit_price' => 35.00, 'higher_price' => 40.00, 'stock' => 25, 'expiration_days' => 90, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA019', 'name' => 'Sublime Chocolate 40g', 'description' => 'Chocolate Sublime con maní 40g', 'unit_price' => 3.50, 'higher_price' => 4.20, 'stock' => 100, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'snacks'],
            ['code' => 'SNA020', 'name' => 'Princesa Chocolate 30g', 'description' => 'Chocolate Princesa con maní 30g', 'unit_price' => 2.80, 'higher_price' => 3.50, 'stock' => 120, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'snacks'],

            // ============ CONSERVAS Y ENLATADOS ============
            ['code' => 'CON001', 'name' => 'Ají Amarillo Molido 200g', 'description' => 'Ají amarillo molido en frasco 200g', 'unit_price' => 8.50, 'higher_price' => 10.00, 'stock' => 50, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON002', 'name' => 'Ají Rocoto Molido 200g', 'description' => 'Ají rocoto molido en frasco 200g', 'unit_price' => 9.50, 'higher_price' => 11.00, 'stock' => 45, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON003', 'name' => 'Ají Panca Molido 200g', 'description' => 'Ají panca molido en frasco 200g', 'unit_price' => 8.00, 'higher_price' => 9.50, 'stock' => 40, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON004', 'name' => 'Pasta de Ají Amarillo 300g', 'description' => 'Pasta concentrada de ají amarillo 300g', 'unit_price' => 12.00, 'higher_price' => 14.00, 'stock' => 48, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON005', 'name' => 'Salsa de Ocopa 200g', 'description' => 'Salsa de ocopa arequipeña 200g', 'unit_price' => 15.00, 'higher_price' => 17.50, 'stock' => 35, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON006', 'name' => 'Salsa Huancaína 200g', 'description' => 'Salsa huancaína lista 200g', 'unit_price' => 14.00, 'higher_price' => 16.00, 'stock' => 38, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON007', 'name' => 'Salsa de Rocoto 200g', 'description' => 'Salsa de rocoto en frasco 200g', 'unit_price' => 13.00, 'higher_price' => 15.00, 'stock' => 42, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON008', 'name' => 'Crema de Ají 180g', 'description' => 'Crema de ají amarillo 180g', 'unit_price' => 11.00, 'higher_price' => 12.50, 'stock' => 36, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON009', 'name' => 'Palta Deshidratada 100g', 'description' => 'Palta hass deshidratada 100g', 'unit_price' => 25.00, 'higher_price' => 28.00, 'stock' => 20, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON010', 'name' => 'Atún Florida en Agua 170g', 'description' => 'Atún Florida en agua 170g', 'unit_price' => 6.50, 'higher_price' => 7.50, 'stock' => 80, 'expiration_days' => 1095, 'promotion_discount' => 5, 'category' => 'conservas'],
            ['code' => 'CON011', 'name' => 'Atún Florida en Aceite 170g', 'description' => 'Atún Florida en aceite vegetal 170g', 'unit_price' => 6.80, 'higher_price' => 7.80, 'stock' => 75, 'expiration_days' => 1095, 'promotion_discount' => 5, 'category' => 'conservas'],
            ['code' => 'CON012', 'name' => 'Filete de Atún Florida 140g', 'description' => 'Filete de atún desmenuzado 140g', 'unit_price' => 7.50, 'higher_price' => 8.50, 'stock' => 65, 'expiration_days' => 1095, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON013', 'name' => 'Caballa en Aceite 170g', 'description' => 'Caballa en aceite vegetal 170g', 'unit_price' => 5.50, 'higher_price' => 6.50, 'stock' => 55, 'expiration_days' => 1095, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON014', 'name' => 'Sardinas en Salsa de Tomate 150g', 'description' => 'Sardinas en salsa de tomate 150g', 'unit_price' => 4.80, 'higher_price' => 5.50, 'stock' => 60, 'expiration_days' => 1095, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON015', 'name' => 'Conserva de Alcachofa 280g', 'description' => 'Alcachofas en conserva 280g', 'unit_price' => 16.00, 'higher_price' => 18.50, 'stock' => 30, 'expiration_days' => 730, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON016', 'name' => 'Conserva de Rocoto 200g', 'description' => 'Rocoto en conserva en rodajas 200g', 'unit_price' => 14.50, 'higher_price' => 16.50, 'stock' => 28, 'expiration_days' => 730, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON017', 'name' => 'Champiñones en Láminas 400g', 'description' => 'Champiñones en láminas en conserva 400g', 'unit_price' => 12.00, 'higher_price' => 13.50, 'stock' => 45, 'expiration_days' => 730, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON018', 'name' => 'Pepinillos en Vinagre 350g', 'description' => 'Pepinillos en vinagre Fanny 350g', 'unit_price' => 8.90, 'higher_price' => 10.00, 'stock' => 40, 'expiration_days' => 730, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON019', 'name' => 'Alcachofas Marinadas 280g', 'description' => 'Alcachofas marinadas en aceite 280g', 'unit_price' => 18.00, 'higher_price' => 20.50, 'stock' => 25, 'expiration_days' => 730, 'promotion_discount' => 0, 'category' => 'conservas'],
            ['code' => 'CON020', 'name' => 'Ajíes en Vinagre 200g', 'description' => 'Ajíes en vinagre mezclados 200g', 'unit_price' => 10.00, 'higher_price' => 11.50, 'stock' => 35, 'expiration_days' => 730, 'promotion_discount' => 0, 'category' => 'conservas'],

            // ============ LÁCTEOS Y DERIVADOS ============
            ['code' => 'LAC001', 'name' => 'Leche Gloria Evaporada 400g', 'description' => 'Leche evaporada Gloria lata 400g', 'unit_price' => 4.20, 'higher_price' => 5.00, 'stock' => 120, 'expiration_days' => 365, 'promotion_discount' => 10, 'category' => 'lacteos'],
            ['code' => 'LAC002', 'name' => 'Leche Gloria Light 400g', 'description' => 'Leche evaporada light Gloria 400g', 'unit_price' => 4.50, 'higher_price' => 5.30, 'stock' => 100, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC003', 'name' => 'Leche Ideal Evaporada 400g', 'description' => 'Leche evaporada Ideal 400g', 'unit_price' => 4.00, 'higher_price' => 4.80, 'stock' => 110, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC004', 'name' => 'Leche Nestlé Evaporada 400g', 'description' => 'Leche evaporada Nestlé 400g', 'unit_price' => 4.30, 'higher_price' => 5.10, 'stock' => 90, 'expiration_days' => 365, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC005', 'name' => 'Leche Laive UHT 1L', 'description' => 'Leche UHT Laive entera 1 litro', 'unit_price' => 5.80, 'higher_price' => 6.80, 'stock' => 85, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC006', 'name' => 'Leche Laive Descremada 1L', 'description' => 'Leche UHT Laive descremada 1 litro', 'unit_price' => 6.00, 'higher_price' => 7.00, 'stock' => 75, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC007', 'name' => 'Yogurt Laive Natural 1kg', 'description' => 'Yogurt natural Laive 1kg', 'unit_price' => 8.50, 'higher_price' => 10.00, 'stock' => 50, 'expiration_days' => 45, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC008', 'name' => 'Yogurt Laive Fresa 1kg', 'description' => 'Yogurt frutado fresa Laive 1kg', 'unit_price' => 9.00, 'higher_price' => 10.50, 'stock' => 45, 'expiration_days' => 45, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC009', 'name' => 'Yogurt Laive Durazno 1kg', 'description' => 'Yogurt frutado durazno Laive 1kg', 'unit_price' => 9.00, 'higher_price' => 10.50, 'stock' => 42, 'expiration_days' => 45, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC010', 'name' => 'Yogurt Gloria Probiotico 900g', 'description' => 'Yogurt probiótico Gloria 900g', 'unit_price' => 10.50, 'higher_price' => 12.00, 'stock' => 40, 'expiration_days' => 45, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC011', 'name' => 'Queso Fresco Mantecoso x kg', 'description' => 'Queso fresco mantecoso por kg', 'unit_price' => 25.00, 'higher_price' => 28.00, 'stock' => 30, 'expiration_days' => 30, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC012', 'name' => 'Queso Andino x kg', 'description' => 'Queso andino semiduro por kg', 'unit_price' => 32.00, 'higher_price' => 36.00, 'stock' => 25, 'expiration_days' => 45, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC013', 'name' => 'Queso Edam Laive x kg', 'description' => 'Queso Edam Laive por kg', 'unit_price' => 45.00, 'higher_price' => 50.00, 'stock' => 20, 'expiration_days' => 60, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC014', 'name' => 'Queso Gouda Laive x kg', 'description' => 'Queso Gouda Laive por kg', 'unit_price' => 48.00, 'higher_price' => 54.00, 'stock' => 18, 'expiration_days' => 60, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC015', 'name' => 'Mantequilla Gloria 100g', 'description' => 'Mantequilla Gloria barra 100g', 'unit_price' => 4.50, 'higher_price' => 5.20, 'stock' => 60, 'expiration_days' => 90, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC016', 'name' => 'Mantequilla Sin Sal Gloria 200g', 'description' => 'Mantequilla sin sal Gloria 200g', 'unit_price' => 8.00, 'higher_price' => 9.50, 'stock' => 50, 'expiration_days' => 90, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC017', 'name' => 'Mantequilla Laive 200g', 'description' => 'Mantequilla Laive 200g', 'unit_price' => 7.50, 'higher_price' => 8.80, 'stock' => 45, 'expiration_days' => 90, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC018', 'name' => 'Crema de Leche Nestlé 200g', 'description' => 'Crema de leche Nestlé 200g', 'unit_price' => 12.00, 'higher_price' => 14.00, 'stock' => 35, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC019', 'name' => 'Nata Gloria 200g', 'description' => 'Nata para cocinar Gloria 200g', 'unit_price' => 11.50, 'higher_price' => 13.00, 'stock' => 40, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'lacteos'],
            ['code' => 'LAC020', 'name' => 'Manjar Blanco Nestlé 200g', 'description' => 'Manjar blanco Nestlé 200g', 'unit_price' => 9.50, 'higher_price' => 11.00, 'stock' => 55, 'expiration_days' => 180, 'promotion_discount' => 0, 'category' => 'lacteos'],
        ];

        $totalProducts = 0;

        foreach ($products as $productData) {
            $categoryId = $categories[$productData['category']]->id;
            $expirationDate = now()->addDays($productData['expiration_days']);

            $product = Products::firstOrCreate(
                ['code' => $productData['code']],
                [
                    'id_categories' => $categoryId,
                    'name' => $productData['name'],
                    'description' => $productData['description'],
                    'unit_price' => $productData['unit_price'],
                    'higher_price' => $productData['higher_price'],
                    'expiration_date' => $expirationDate,
                    'promotion_discount' => $productData['promotion_discount'],
                    'state' => 'active',
                    // Costo de demostración: ~72 % del precio (margen típico de bodega).
                    'cost_price' => round($productData['unit_price'] * 0.72, 2),
                ]
            );

            // Stock en la primera sucursal, con su saldo inicial en el kardex (ADR-010).
            if ($product->wasRecentlyCreated) {
                $ledger->move($product->id, $firstBranch->id, (int) $productData['stock'], StockMovement::INITIAL, null, 'Catálogo de demostración');
            }
            $totalProducts++;
        }

        $this->command->info("{$totalProducts} productos peruanos creados exitosamente.");
    }
}
