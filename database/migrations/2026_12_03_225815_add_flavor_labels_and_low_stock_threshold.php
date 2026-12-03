<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sabores y empaques que se cobran igual (docs/04 §10): cada código adicional lleva un nombre corto
 * («Fresa», «Pack x6») para que el dueño reconozca qué es. Y el aviso de stock bajo deja de ser 5 fijo
 * para todo el catálogo: cada producto dice desde cuántas unidades avisar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_barcodes', function (Blueprint $table) {
            $table->string('label', 40)->nullable()->after('units_per_pack');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('low_stock_at')->default(5)->after('icbper');
        });
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_low_stock_at_range CHECK (low_stock_at <= 100000)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_low_stock_at_range');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('low_stock_at'));
        Schema::table('product_barcodes', fn (Blueprint $table) => $table->dropColumn('label'));
    }
};
