<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pago dividido (docs/04 §16): una venta pagada con dos o más medios guarda cuánto entró por cada uno,
 * [{"method": "yape", "amount": 10.00}, …]. null = un solo medio (payment_method), como las ventas existentes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->jsonb('payments')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('payments');
        });
    }
};
