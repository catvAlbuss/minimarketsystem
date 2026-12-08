<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «Llegó mercadería» (docs/04 §14): lo que se compra en el mercado o a un repartidor sin registro se
 * anota igual, con su costo, sin elegir proveedor. Las compras existentes conservan el suyo.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE buys ALTER COLUMN id_provider DROP NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE buys ALTER COLUMN id_provider SET NOT NULL');
    }
};
