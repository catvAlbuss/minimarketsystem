<?php

use App\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Consultas de DNI por minimarket (docs/11 §3): cada tienda conecta SU cuenta de json.pe o apisperu (los
 * términos de ambos prohíben compartir un token entre clientes) y paga su consumo directo; el token va
 * cifrado. El uso se cuenta por mes para mostrarlo en Ajustes y en el panel de la plataforma.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_lookup_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(RowLevelSecurity::currentTenantDefault());
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->string('provider', 20);
            $table->text('token'); // cifrado
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique('tenant_id');
        });
        RowLevelSecurity::enable('document_lookup_settings');

        Schema::create('document_lookup_usage', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(RowLevelSecurity::currentTenantDefault());
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->char('period', 7); // 2026-11
            $table->string('provider', 20);
            $table->unsignedInteger('queries')->default(0);
            $table->unsignedInteger('cache_hits')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'period', 'provider']);
        });
        RowLevelSecurity::enable('document_lookup_usage');
    }

    public function down(): void
    {
        Schema::dropIfExists('document_lookup_usage');
        Schema::dropIfExists('document_lookup_settings');
    }
};
