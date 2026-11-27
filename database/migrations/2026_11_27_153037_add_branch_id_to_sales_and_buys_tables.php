<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ventas y compras pasan a tener su sucursal explícita (Fase 0, bloque 2 de autorización).
 *
 * Antes la sucursal se deducía recorriendo detalle → producto → categoría: frágil (una venta sin detalles
 * no pertenecía a ninguna sucursal), lenta y fácil de olvidar en una consulta. Ahora cada Policy compara
 * directamente branch_id con la sucursal del usuario.
 *
 * nullOnDelete: borrar una sucursal no borra su historial de ventas ni compras.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sales', 'buys'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->index(['branch_id', 'created_at']);
            });
        }

        // Relleno desde el primer detalle de cada documento (producto → categoría → sucursal).
        DB::statement('
            UPDATE sales SET branch_id = (
                SELECT c.id_branches FROM sale_details d
                JOIN products p ON p.id = d.id_products
                JOIN categories c ON c.id = p.id_categories
                WHERE d.id_sales = sales.id
                ORDER BY d.id LIMIT 1
            )
        ');

        DB::statement('
            UPDATE buys SET branch_id = (
                SELECT c.id_branches FROM buy_details d
                JOIN products p ON p.id = d.id_products
                JOIN categories c ON c.id = p.id_categories
                WHERE d.id_buys = buys.id
                ORDER BY d.id LIMIT 1
            )
        ');

        // Compras sin detalles: la sucursal de quien las registró.
        DB::statement('
            UPDATE buys SET branch_id = (SELECT u.branch_id FROM users u WHERE u.id = buys.id_users)
            WHERE branch_id IS NULL
        ');
    }

    public function down(): void
    {
        foreach (['sales', 'buys'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropIndex(['branch_id', 'created_at']);
                $table->dropConstrainedForeignId('branch_id');
            });
        }
    }
};
