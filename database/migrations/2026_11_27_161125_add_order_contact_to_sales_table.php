<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Datos de contacto del pedido online, guardados en el pedido y no en la ficha del cliente.
 *
 * Antes el checkout público hacía updateOrCreate por DNI: cualquiera podía sobrescribir el nombre,
 * email, teléfono y dirección de un cliente existente (C5). Ahora la ficha no se toca desde la API
 * pública; quién recibe y dónde se entrega cada pedido vive aquí.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('contact_name')->nullable();
            $table->string('contact_document', 11)->nullable();
            $table->string('contact_phone', 15)->nullable();
            $table->string('contact_email')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropColumn(['contact_name', 'contact_document', 'contact_phone', 'contact_email', 'expired_at']);
        });
    }
};
