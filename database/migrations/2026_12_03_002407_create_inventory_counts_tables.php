<?php

use App\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Conteo de inventario por escaneo (docs/04 §8). Varias personas cuentan a la vez la misma sucursal; cada
 * escaneo suma a la línea del producto. Al aplicar, la diferencia entra al kardex como ajuste.
 *
 * global_products: nombre, marca e imagen de un EAN según Open Food Facts (datos públicos, sin precios ni
 * stock de ningún minimarket), para autocompletar el alta de productos. Sin tenant y sin RLS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_counts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(RowLevelSecurity::currentTenantDefault());
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('status', 12)->default('open'); // open | applied | cancelled
            $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedInteger('adjusted_products')->default(0);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id', 'id']);
        });
        DB::statement("ALTER TABLE inventory_counts ADD CONSTRAINT inventory_counts_status_check CHECK (status IN ('open', 'applied', 'cancelled'))");
        // Un solo conteo abierto por sucursal: todos los que cuentan escanean en el mismo.
        DB::statement("CREATE UNIQUE INDEX inventory_counts_one_open_per_branch ON inventory_counts (branch_id) WHERE status = 'open'");
        RowLevelSecurity::enable('inventory_counts');

        Schema::create('inventory_count_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(RowLevelSecurity::currentTenantDefault());
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreignId('inventory_count_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('counted')->default(0);
            // Stock del sistema en el último escaneo: al aplicar, lo vendido después no se cuenta como faltante.
            $table->integer('system_at_scan')->default(0);
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['inventory_count_id', 'product_id']);
        });
        RowLevelSecurity::enable('inventory_count_lines');

        Schema::create('global_products', function (Blueprint $table) {
            $table->string('ean', 14)->primary();
            $table->string('name')->nullable(); // null = Open Food Facts no lo tiene (se reintenta en 30 días)
            $table->string('brand')->nullable();
            $table->string('quantity', 60)->nullable();
            $table->string('image_url', 500)->nullable();
            $table->string('source', 20)->default('openfoodfacts');
            $table->timestamp('fetched_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('global_products');
        Schema::dropIfExists('inventory_count_lines');
        Schema::dropIfExists('inventory_counts');
    }
};
