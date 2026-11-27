<?php

use App\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kardex (Fase 2.2): cada cambio de stock queda registrado, con su motivo, su documento y el saldo
 * resultante. products.stock es el saldo vigente; stock_movements explica cómo se llegó a él.
 * Solo App\Inventory\StockLedger escribe aquí; los movimientos no se editan ni se borran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(RowLevelSecurity::currentTenantDefault());
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            // initial | sale | online_order | release | purchase | adjustment
            $table->string('type', 20);
            $table->integer('quantity'); // con signo: + entra, − sale
            $table->integer('balance_after');
            $table->nullableMorphs('reference'); // Sale, Buy…
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'product_id', 'id']);
            $table->index(['tenant_id', 'branch_id', 'created_at']);
        });

        RowLevelSecurity::enable('stock_movements');

        // Saldo inicial de los productos existentes, para que el kardex cuadre con products.stock.
        // RLS está forzado también para el dueño: se suspende solo durante este relleno.
        $tables = ['products', 'categories', 'stock_movements'];
        foreach ($tables as $rlsTable) {
            DB::statement("ALTER TABLE {$rlsTable} NO FORCE ROW LEVEL SECURITY");
        }
        DB::statement("
            INSERT INTO stock_movements (tenant_id, branch_id, product_id, type, quantity, balance_after, reason, created_at)
            SELECT p.tenant_id, c.id_branches, p.id, 'initial', p.stock, p.stock, 'Saldo inicial del kardex', now()
            FROM products p JOIN categories c ON c.id = p.id_categories
        ");
        foreach ($tables as $rlsTable) {
            DB::statement("ALTER TABLE {$rlsTable} FORCE ROW LEVEL SECURITY");
        }

        // Compras: fecha de recepción (sumar el stock una sola vez).
        Schema::table('buys', function (Blueprint $table) {
            $table->timestamp('received_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('buys', fn (Blueprint $table) => $table->dropColumn('received_at'));
        Schema::dropIfExists('stock_movements');
    }
};
