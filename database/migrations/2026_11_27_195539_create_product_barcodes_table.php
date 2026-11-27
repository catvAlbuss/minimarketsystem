<?php

use App\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Códigos de barras de un producto (Fase 4, docs/04): además de su código principal (products.code),
 * un producto puede tener varios EAN/UPC: el de la unidad, el del pack x6 (units_per_pack = 6) o el del
 * proveedor. Únicos por minimarket: un escaneo identifica un solo producto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_barcodes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(RowLevelSecurity::currentTenantDefault());
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('barcode', 32);
            $table->unsignedInteger('units_per_pack')->default(1);
            $table->timestamps();

            $table->unique(['tenant_id', 'barcode']);
            $table->index('product_id');
        });
        DB::statement('ALTER TABLE product_barcodes ADD CONSTRAINT product_barcodes_units_positive CHECK (units_per_pack > 0)');
        RowLevelSecurity::enable('product_barcodes');
    }

    public function down(): void
    {
        Schema::dropIfExists('product_barcodes');
    }
};
