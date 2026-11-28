<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Padrón reducido del RUC de SUNAT (docs/11 §3): datos públicos, iguales para todos los minimarkets,
 * por eso es una tabla de plataforma sin tenant_id ni RLS. Se carga cada noche con
 * `sunat:padron-import` (más de 11 millones de filas) y se consulta por clave primaria.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sunat_taxpayers', function (Blueprint $table) {
            $table->char('ruc', 11)->primary();
            $table->string('name', 200);
            $table->string('status', 40);
            $table->string('domicile_condition', 40);
            $table->char('ubigeo', 6)->nullable();
            $table->string('address', 300)->nullable();
        });

        Schema::create('sunat_padron_imports', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->default('running');
            $table->timestamp('source_modified_at')->nullable();
            $table->unsignedBigInteger('rows_read')->default(0);
            $table->unsignedBigInteger('rows_changed')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sunat_padron_imports');
        Schema::dropIfExists('sunat_taxpayers');
    }
};
