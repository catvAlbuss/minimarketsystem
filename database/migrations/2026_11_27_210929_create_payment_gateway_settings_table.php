<?php

use App\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pasarela de pago de cada minimarket (docs/14 §4.B): cada tienda cobra con SUS credenciales de Culqi y
 * recibe su dinero directo; Hyper solo integra. La llave secreta se guarda cifrada (APP_KEY).
 * Los pedidos guardan la referencia del cargo y cuándo se pagó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(RowLevelSecurity::currentTenantDefault());
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->string('provider', 20)->default('culqi');
            $table->string('public_key', 120)->nullable();
            $table->text('secret_key')->nullable(); // cifrada
            $table->boolean('enabled')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'provider']);
        });
        RowLevelSecurity::enable('payment_gateway_settings');

        Schema::table('sales', function (Blueprint $table) {
            $table->string('payment_reference', 80)->nullable();
            $table->timestamp('paid_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn(['payment_reference', 'paid_at']));
        Schema::dropIfExists('payment_gateway_settings');
    }
};
