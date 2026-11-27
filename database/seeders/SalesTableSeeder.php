<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Products;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\User;
use Illuminate\Database\Seeder;

class SalesTableSeeder extends Seeder
{
    public function run(): void
    {
        $customer = Customer::first();
        $user = User::where('role', 'cashier')->orWhere('role', 'cajero')->first();

        if (! $customer) {
            $this->command->error('No hay clientes disponibles. Ejecuta primero GuestCustomerSeeder.');

            return;
        }

        if (! $user) {
            $user = User::first();
        }

        // Obtener algunos productos para las ventas
        $products = Products::where('state', 'active')->limit(10)->get();

        if ($products->count() < 4) {
            $this->command->error('No hay suficientes productos. Ejecuta primero ProductsTableSeeder.');

            return;
        }

        // Venta 1: Pago Yape + Recojo en tienda
        $sale1 = Sale::create([
            'id_customers' => $customer->id,
            'id_users' => $user->id,
            'voucher_number' => 'VNT-YAPE-STORE-001',
            'igv' => 0.18,
            'total' => 45.90,
            'payment_method' => 'yape',
            'voucher' => 'ticket',
            'document' => null,
            'date_time' => now()->subDays(2),
            'status' => 'completed',
            'delivery_type' => 'store',
            'customer_lat' => null,
            'customer_lng' => null,
            'customer_address' => null,
            'delivery_distance' => null,
            'delivery_fee' => 0,
        ]);

        // Detalles de venta 1
        SaleDetail::create([
            'id_sales' => $sale1->id,
            'id_products' => $products[0]->id,
            'quantity' => 2,
            'discount' => 0,
            'sub_total' => $products[0]->unit_price * 2,
            'product_name' => $products[0]->name,
            'unit_cost' => $products[0]->cost_price,
        ]);
        SaleDetail::create([
            'id_sales' => $sale1->id,
            'id_products' => $products[1]->id,
            'quantity' => 1,
            'discount' => 0,
            'sub_total' => $products[1]->unit_price,
            'product_name' => $products[1]->name,
            'unit_cost' => $products[1]->cost_price,
        ]);

        // Venta 2: Pago Yape + Delivery (recojo en casa)
        $sale2 = Sale::create([
            'id_customers' => $customer->id,
            'id_users' => $user->id,
            'voucher_number' => 'VNT-YAPE-DELIVERY-002',
            'igv' => 0.18,
            'total' => 78.50,
            'payment_method' => 'yape',
            'voucher' => 'ticket',
            'document' => null,
            'date_time' => now()->subDays(1),
            'status' => 'completed',
            'delivery_type' => 'delivery',
            'customer_lat' => -12.046374,
            'customer_lng' => -77.042793,
            'customer_address' => 'Av. Los Precursores 123, Lima - Santiago de Surco',
            'delivery_distance' => 3.5,
            'delivery_fee' => 8.00,
        ]);

        // Detalles de venta 2
        SaleDetail::create([
            'id_sales' => $sale2->id,
            'id_products' => $products[2]->id,
            'quantity' => 3,
            'discount' => 0,
            'sub_total' => $products[2]->unit_price * 3,
            'product_name' => $products[2]->name,
            'unit_cost' => $products[2]->cost_price,
        ]);
        SaleDetail::create([
            'id_sales' => $sale2->id,
            'id_products' => $products[3]->id,
            'quantity' => 2,
            'discount' => 0,
            'sub_total' => $products[3]->unit_price * 2,
            'product_name' => $products[3]->name,
            'unit_cost' => $products[3]->cost_price,
        ]);

        // Venta 3: Pago Efectivo + Recojo en tienda
        $sale3 = Sale::create([
            'id_customers' => $customer->id,
            'id_users' => $user->id,
            'voucher_number' => 'VNT-CASH-STORE-003',
            'igv' => 0.18,
            'total' => 32.80,
            'payment_method' => 'cash',
            'voucher' => 'ticket',
            'document' => null,
            'date_time' => now()->subHours(6),
            'status' => 'completed',
            'delivery_type' => 'store',
            'customer_lat' => null,
            'customer_lng' => null,
            'customer_address' => null,
            'delivery_distance' => null,
            'delivery_fee' => 0,
        ]);

        // Detalles de venta 3
        SaleDetail::create([
            'id_sales' => $sale3->id,
            'id_products' => $products[4]->id,
            'quantity' => 1,
            'discount' => 0,
            'sub_total' => $products[4]->unit_price,
            'product_name' => $products[4]->name,
            'unit_cost' => $products[4]->cost_price,
        ]);
        SaleDetail::create([
            'id_sales' => $sale3->id,
            'id_products' => $products[5]->id,
            'quantity' => 2,
            'discount' => 0,
            'sub_total' => $products[5]->unit_price * 2,
            'product_name' => $products[5]->name,
            'unit_cost' => $products[5]->cost_price,
        ]);

        // Venta 4: Pago en Otros (Plin) + Recojo en tienda
        $sale4 = Sale::create([
            'id_customers' => $customer->id,
            'id_users' => $user->id,
            'voucher_number' => 'VNT-PLIN-STORE-004',
            'igv' => 0.18,
            'total' => 56.40,
            'payment_method' => 'plin',
            'voucher' => 'ticket',
            'document' => null,
            'date_time' => now()->subHours(2),
            'status' => 'completed',
            'delivery_type' => 'store',
            'customer_lat' => null,
            'customer_lng' => null,
            'customer_address' => null,
            'delivery_distance' => null,
            'delivery_fee' => 0,
        ]);

        // Detalles de venta 4
        SaleDetail::create([
            'id_sales' => $sale4->id,
            'id_products' => $products[6]->id,
            'quantity' => 2,
            'discount' => 0,
            'sub_total' => $products[6]->unit_price * 2,
            'product_name' => $products[6]->name,
            'unit_cost' => $products[6]->cost_price,
        ]);
        SaleDetail::create([
            'id_sales' => $sale4->id,
            'id_products' => $products[7]->id,
            'quantity' => 1,
            'discount' => 0,
            'sub_total' => $products[7]->unit_price,
            'product_name' => $products[7]->name,
            'unit_cost' => $products[7]->cost_price,
        ]);

        $this->command->info('4 ventas de prueba creadas exitosamente:');
        $this->command->info('- Venta 1: Yape + Recojo en tienda');
        $this->command->info('- Venta 2: Yape + Delivery (con ubicación)');
        $this->command->info('- Venta 3: Efectivo + Recojo en tienda');
        $this->command->info('- Venta 4: Plin (Otros) + Recojo en tienda');

        // Las ventas de demostración son de la primera sucursal (la que tiene el stock de demostración).
        Sale::query()->whereNull('branch_id')->update(['branch_id' => Branch::query()->orderBy('id')->value('id')]);
    }
}
