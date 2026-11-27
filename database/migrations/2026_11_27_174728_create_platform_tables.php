<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plataforma Hyper (Fase 3.1): administradores de la plataforma, planes, suscripciones y pagos.
 * Tablas de plataforma: sin tenant_id ni RLS (la plataforma ve todos los minimarkets).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->string('billing_cycle', 10); // monthly | annual
            $table->unsignedInteger('price_cents');
            $table->string('currency', 3)->default('PEN');
            // Límites: null = sin límite. Claves: branches, users.
            $table->json('limits');
            // Funciones: storefront, delivery, custom_domain, marketplace, reports.
            $table->json('features');
            $table->boolean('is_public')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            // trialing | active | past_due | suspended | cancelled
            $table->string('status', 20);
            // Copia del plan al contratarlo: editar el plan no altera contratos vigentes.
            $table->unsignedInteger('price_cents');
            $table->json('limits');
            $table->json('features');
            $table->timestamp('current_period_end');
            $table->timestamp('grace_ends_at')->nullable();
            $table->string('provider', 20)->default('manual'); // manual | culqi
            $table->string('provider_ref')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->string('method', 20); // yape | transfer | card | cash
            $table->string('reference')->nullable();
            $table->timestamp('paid_at');
            $table->timestamp('period_end'); // hasta cuándo extiende la suscripción
            $table->foreignId('recorded_by')->constrained('platform_users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('platform_users');
    }
};
