<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SaleController::ship/deliver escribían shipped_at y delivered_at, columnas que no existían:
 * Eloquent las descartaba en silencio y se perdía la fecha de envío y entrega (hallazgo A1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['approved_at', 'shipped_at', 'delivered_at']);
        });
    }
};
