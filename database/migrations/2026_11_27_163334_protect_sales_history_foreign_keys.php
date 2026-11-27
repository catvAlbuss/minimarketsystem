<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El historial de ventas y compras no se borra en cascada (S-H10).
 *
 * Antes: borrar un usuario borraba sus ventas y compras; borrar un cliente, sus pedidos; borrar un
 * producto, las líneas de venta que lo incluían (y los reportes cambiaban hacia atrás).
 *
 * Ahora:
 * - Usuarios, clientes, productos y proveedores usan soft delete (columna deleted_at): se ocultan,
 *   pero las ventas siguen apuntando a ellos.
 * - Las claves foráneas del historial pasan a RESTRICT: ni un borrado físico puede arrastrarlo.
 * - Relaciones que no son historial pasan a SET NULL (la sucursal no desaparece si se borra su
 *   responsable; el proveedor no desaparece con su producto).
 */
return new class extends Migration
{
    /** tabla => [columna => tabla referenciada] */
    private const RESTRICT = [
        'sales' => ['id_customers' => 'customers', 'id_users' => 'users'],
        'sale_details' => ['id_products' => 'products'],
        'buys' => ['id_provider' => 'providers', 'id_users' => 'users'],
        'buy_details' => ['id_products' => 'products'],
        'products' => ['id_categories' => 'categories'],
    ];

    /** tabla => [columna => tabla referenciada] (pasan a nullable) */
    private const NULL_ON_DELETE = [
        'branches' => ['id_users' => 'users'],
        'customers' => ['user_id' => 'users'],
        'providers' => ['id_products' => 'products'],
    ];

    private const SOFT_DELETES = ['users', 'customers', 'products', 'providers'];

    public function up(): void
    {
        foreach (self::SOFT_DELETES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->softDeletes());
        }

        foreach (self::RESTRICT as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column => $references) {
                    $t->dropForeign([$column]);
                    $t->foreign($column)->references('id')->on($references)->restrictOnDelete();
                }
            });
        }

        foreach (self::NULL_ON_DELETE as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column => $references) {
                    $t->dropForeign([$column]);
                    $t->unsignedBigInteger($column)->nullable()->change();
                    $t->foreign($column)->references('id')->on($references)->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        foreach ([...self::RESTRICT, ...self::NULL_ON_DELETE] as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column => $references) {
                    $t->dropForeign([$column]);
                    $t->foreign($column)->references('id')->on($references)->cascadeOnDelete();
                }
            });
        }

        foreach (self::SOFT_DELETES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropSoftDeletes());
        }
    }
};
