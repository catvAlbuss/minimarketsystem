<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seguimiento del pedido online sin cuenta (como las grandes cadenas): cada pedido tiene un token
 * aleatorio largo; el enlace /pedido/{token} muestra su estado. No es adivinable ni secuencial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('tracking_token', 48)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn('tracking_token'));
    }
};
