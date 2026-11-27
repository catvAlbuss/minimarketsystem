<?php

use App\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multisede (ADR-010): un catálogo por minimarket y el stock por sucursal.
 *
 * - inventory_stocks: saldo de cada producto en cada sucursal. Una sucursal "maneja" un producto si
 *   tiene su fila (aunque esté en 0). Es la única fuente del stock: products.stock desaparece, para
 *   que no haya dos números que puedan diferir.
 * - categories deja de pertenecer a una sucursal: es del catálogo del minimarket.
 * - promotions tiene su propia sucursal (antes se deducía de la categoría del producto).
 *
 * Los datos existentes se pasan con RLS suspendido solo durante el relleno (RLS está forzado también
 * para el dueño del esquema).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_stocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(RowLevelSecurity::currentTenantDefault());
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->integer('quantity')->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'product_id']);
            $table->index(['tenant_id', 'product_id']);
        });
        DB::statement('ALTER TABLE inventory_stocks ADD CONSTRAINT inventory_stocks_quantity_non_negative CHECK (quantity >= 0)');
        RowLevelSecurity::enable('inventory_stocks');

        Schema::table('promotions', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->index(['tenant_id', 'branch_id', 'name_promotion']);
        });

        $tables = ['products', 'categories', 'inventory_stocks', 'promotions'];
        foreach ($tables as $rlsTable) {
            DB::statement("ALTER TABLE {$rlsTable} NO FORCE ROW LEVEL SECURITY");
        }
        DB::statement('
            INSERT INTO inventory_stocks (tenant_id, branch_id, product_id, quantity, created_at, updated_at)
            SELECT p.tenant_id, c.id_branches, p.id, GREATEST(p.stock, 0), now(), now()
            FROM products p JOIN categories c ON c.id = p.id_categories
            WHERE c.id_branches IS NOT NULL
        ');
        DB::statement('
            UPDATE promotions pr SET branch_id = c.id_branches
            FROM products p JOIN categories c ON c.id = p.id_categories
            WHERE p.id = pr.id_products
        ');
        foreach ($tables as $rlsTable) {
            DB::statement("ALTER TABLE {$rlsTable} FORCE ROW LEVEL SECURITY");
        }

        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('stock'));
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('id_branches'));
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->foreignId('id_branches')->nullable()->constrained('branches');
        });
        Schema::table('products', fn (Blueprint $table) => $table->integer('stock')->default(0));
        Schema::table('promotions', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'branch_id', 'name_promotion']);
            $table->dropConstrainedForeignId('branch_id');
        });
        Schema::dropIfExists('inventory_stocks');
    }
};
