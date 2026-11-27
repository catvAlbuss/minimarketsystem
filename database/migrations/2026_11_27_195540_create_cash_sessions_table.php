<?php

use App\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turnos de caja (Fase 4): apertura con fondo inicial y cierre con arqueo. Las ventas en caja del
 * cajero se asocian a su turno abierto; al cerrar se guarda el resumen por medio de pago, el efectivo
 * esperado (fondo + ventas en efectivo), el contado y la diferencia. Un cerrado no se modifica.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(RowLevelSecurity::currentTenantDefault());
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->decimal('opening_amount', 12, 2);
            $table->timestamp('opened_at');
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->decimal('expected_cash', 12, 2)->nullable();
            $table->decimal('counted_cash', 12, 2)->nullable();
            $table->decimal('difference', 12, 2)->nullable();
            $table->jsonb('totals')->nullable(); // {cash: {count, total}, card: …}
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id', 'id']);
        });
        // Un solo turno abierto por cajero.
        DB::statement('CREATE UNIQUE INDEX cash_sessions_one_open_per_user ON cash_sessions (tenant_id, user_id) WHERE closed_at IS NULL');
        DB::statement('ALTER TABLE cash_sessions ADD CONSTRAINT cash_sessions_amounts_non_negative CHECK (opening_amount >= 0 AND (counted_cash IS NULL OR counted_cash >= 0))');
        RowLevelSecurity::enable('cash_sessions');

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('cash_session_id')->nullable()->constrained('cash_sessions')->restrictOnDelete();
            $table->index('cash_session_id');
        });
    }

    public function down(): void
    {
        Schema::table('sales', fn (Blueprint $table) => $table->dropConstrainedForeignId('cash_session_id'));
        Schema::dropIfExists('cash_sessions');
    }
};
