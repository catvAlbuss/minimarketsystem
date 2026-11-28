<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Consultas DNI incluidas en cada plan (docs/11 §3): se agregan al catálogo y a las suscripciones vigentes,
 * que guardan su copia de los límites como contrato. Sin la clave, el plan no incluye consultas (0).
 */
return new class extends Migration
{
    /** @var array<string, int> */
    private const QUOTAS = ['individual' => 100, 'negocio' => 300, 'multisede' => 1000, 'empresarial' => 3000];

    public function up(): void
    {
        foreach (self::QUOTAS as $code => $quota) {
            DB::statement(
                "UPDATE plans SET limits = (limits::jsonb || jsonb_build_object('dni_lookups', ?::int))::json WHERE code LIKE ?",
                [$quota, "{$code}-%"],
            );
            DB::statement(
                "UPDATE subscriptions s SET limits = (s.limits::jsonb || jsonb_build_object('dni_lookups', ?::int))::json
                 FROM plans p WHERE p.id = s.plan_id AND p.code LIKE ? AND NOT jsonb_exists(s.limits::jsonb, 'dni_lookups')",
                [$quota, "{$code}-%"],
            );
        }
    }

    public function down(): void
    {
        DB::statement("UPDATE plans SET limits = (limits::jsonb - 'dni_lookups')::json");
        DB::statement("UPDATE subscriptions SET limits = (limits::jsonb - 'dni_lookups')::json");
    }
};
