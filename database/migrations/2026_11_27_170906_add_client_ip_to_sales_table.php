<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IP de origen de los pedidos online: permite limitar cuántas unidades tiene apartadas en pedidos
 * pendientes una misma IP (M1, verificación de cierre de la Fase 0).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('client_ip', 45)->nullable();
            $table->index(['client_ip', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['client_ip', 'status']);
            $table->dropColumn('client_ip');
        });
    }
};
