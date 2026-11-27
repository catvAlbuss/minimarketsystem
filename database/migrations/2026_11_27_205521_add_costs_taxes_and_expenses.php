<?php

use App\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rentabilidad y compatibilidad con SUNAT (revisión de MultiFarma, docs/11).
 *
 * - products.cost_price: costo unitario (se ingresa en la ficha y se recalcula como costo promedio con
 *   cada compra recibida). De ahí salen ganancias y pérdidas.
 * - products.tax_affectation (catálogo 07 de SUNAT: 10 gravado, 20 exonerado, 30 inafecto) y
 *   products.unit_code (catálogo 03: NIU unidad, KGM kilo, LTR litro, ZZ servicio); icbper para bolsas.
 * - sale_details guarda el nombre y el costo del producto al vender: el reporte no cambia si después se
 *   edita la ficha.
 * - expenses: gastos externos (almuerzo, pasajes, servicios). Si se pagan desde la caja llevan el turno y
 *   se descuentan del efectivo esperado en el arqueo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('cost_price', 12, 4)->default(0);
            $table->string('tax_affectation', 2)->default('10');
            $table->string('unit_code', 3)->default('NIU');
            $table->boolean('icbper')->default(false);
        });
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_tax_affectation_check CHECK (tax_affectation IN ('10', '20', '30'))");
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_unit_code_check CHECK (unit_code IN ('NIU', 'KGM', 'LTR', 'ZZ'))");
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_cost_price_non_negative CHECK (cost_price >= 0)');

        Schema::table('sale_details', function (Blueprint $table) {
            $table->string('product_name')->nullable();
            $table->decimal('unit_cost', 12, 4)->default(0);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(RowLevelSecurity::currentTenantDefault());
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('cash_session_id')->nullable()->constrained('cash_sessions')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 30); // food | transport | services | supplies | other
            $table->decimal('amount', 12, 2);
            $table->string('description', 255);
            $table->timestamp('spent_at');
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id', 'spent_at']);
            $table->index('cash_session_id');
        });
        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_amount_positive CHECK (amount > 0)');
        RowLevelSecurity::enable('expenses');
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::table('sale_details', fn (Blueprint $table) => $table->dropColumn(['product_name', 'unit_cost']));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['cost_price', 'tax_affectation', 'unit_code', 'icbper']));
    }
};
