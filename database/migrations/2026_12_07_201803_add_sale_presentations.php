<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Presentaciones de venta (docs/04 §11): un producto se vende por unidad y también por paquete (six pack,
 * caja x24, paquete x20) con su propio precio. El stock sigue en unidades.
 *
 * - product_barcodes con units_per_pack > 1 es una presentación: price es su precio (null = unidades ×
 *   precio unitario, como antes) y barcode es opcional (un paquete armado en la tienda no tiene código).
 * - sale_details.quantity sigue en unidades (stock, anulaciones y reportes no cambian); la línea guarda
 *   qué presentación se vendió para mostrarla en el ticket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_barcodes', function (Blueprint $table) {
            $table->string('barcode', 32)->nullable()->change();
            $table->decimal('price', 10, 2)->nullable()->after('units_per_pack');
        });
        DB::statement('ALTER TABLE product_barcodes ADD CONSTRAINT product_barcodes_price_positive CHECK (price IS NULL OR price > 0)');
        // Sin código solo un paquete: un sabor (1 unidad) se reconoce únicamente por su código.
        DB::statement('ALTER TABLE product_barcodes ADD CONSTRAINT product_barcodes_code_or_pack CHECK (barcode IS NOT NULL OR units_per_pack > 1)');

        Schema::table('sale_details', function (Blueprint $table) {
            $table->foreignId('presentation_id')->nullable()->after('id_products')->constrained('product_barcodes')->nullOnDelete();
            $table->string('presentation_name', 60)->nullable()->after('presentation_id');
            $table->unsignedInteger('presentation_units')->nullable()->after('presentation_name');
        });
    }

    public function down(): void
    {
        Schema::table('sale_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('presentation_id');
            $table->dropColumn(['presentation_name', 'presentation_units']);
        });
        DB::statement('ALTER TABLE product_barcodes DROP CONSTRAINT IF EXISTS product_barcodes_code_or_pack');
        DB::statement('ALTER TABLE product_barcodes DROP CONSTRAINT IF EXISTS product_barcodes_price_positive');
        DB::table('product_barcodes')->whereNull('barcode')->delete();
        Schema::table('product_barcodes', function (Blueprint $table) {
            $table->dropColumn('price');
            $table->string('barcode', 32)->nullable(false)->change();
        });
    }
};
