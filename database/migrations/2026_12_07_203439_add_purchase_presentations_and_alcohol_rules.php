<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compras por caja y bebidas alcohólicas (docs/04 §11). Todo es aditivo: lo existente sigue igual.
 *
 * - buy_details: la línea recuerda si se pidió por caja (3 cajas x24). quantity sigue en unidades (72),
 *   así recibir la compra, el costo promedio y el kardex no cambian.
 * - products.is_alcoholic: pide mayoría de edad en la tienda online y respeta el horario y la ley seca.
 * - tenants.alcohol_rules: horario permitido (ordenanza del distrito) y fechas de ley seca del minimarket.
 *   Vacío = sin restricciones, como hasta ahora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buy_details', function (Blueprint $table) {
            $table->foreignId('presentation_id')->nullable()->after('id_products')->constrained('product_barcodes')->nullOnDelete();
            $table->string('presentation_name', 60)->nullable()->after('presentation_id');
            $table->unsignedInteger('presentation_units')->nullable()->after('presentation_name');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_alcoholic')->default(false);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->jsonb('alcohol_rules')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('alcohol_rules'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('is_alcoholic'));
        Schema::table('buy_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('presentation_id');
            $table->dropColumn(['presentation_name', 'presentation_units']);
        });
    }
};
