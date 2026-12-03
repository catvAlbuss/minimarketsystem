<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo colaborativo por EAN (docs/04 §8): el nombre con el que cada minimarket registró un código
 * comercial (GTIN). Cuando dos o más minimarkets coinciden, ese nombre se sugiere a los demás.
 *
 * Sin RLS a propósito: la sugerencia necesita contar entre minimarkets. Solo guarda el código y el
 * nombre (datos impresos en el empaque); nunca precio, stock ni nada propio de la tienda. El tenant_id
 * sale siempre del TenantContext y nunca se devuelve a otra tienda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('global_product_contributions', function (Blueprint $table) {
            $table->string('ean', 14);
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            // Nombre normalizado (mayúsculas, espacios simples) para agrupar variantes de escritura.
            $table->string('name_key');
            $table->timestamps();

            $table->primary(['ean', 'tenant_id']);
            $table->index(['ean', 'name_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('global_product_contributions');
    }
};
