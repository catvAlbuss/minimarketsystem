<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La caja busca clientes por DNI (8 dígitos) o RUC (11, para facturas). La columna dni era de 8 y un
 * RUC provocaba un error 500 en PostgreSQL (S-M8). Se amplía y se registra el tipo de documento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('dni', 11)->change();
            $table->string('document_type', 3)->default('dni')->after('dni');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('document_type');
            $table->string('dni', 8)->change();
        });
    }
};
