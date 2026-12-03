<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La fecha de vencimiento pasa a ser opcional: muchos productos (abarrotes, limpieza) no la tienen o no se
 * conoce al darlos de alta, y exigirla frenaba el registro rápido del catálogo.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE products ALTER COLUMN expiration_date DROP NOT NULL');
    }

    public function down(): void
    {
        DB::statement('UPDATE products SET expiration_date = CURRENT_DATE + 365 WHERE expiration_date IS NULL');
        DB::statement('ALTER TABLE products ALTER COLUMN expiration_date SET NOT NULL');
    }
};
