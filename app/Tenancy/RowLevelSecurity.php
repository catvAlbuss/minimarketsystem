<?php

namespace App\Tenancy;

use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

/**
 * Row Level Security de PostgreSQL para las tablas de un minimarket, usado desde las migraciones.
 *
 * Una tabla protegida solo expone (y solo acepta) filas cuyo tenant_id coincide con app_current_tenant_id(),
 * el tenant que la app fija para la petición o el job. Sin tenant fijado no expone nada: falla cerrado.
 * FORCE aplica la política también al dueño de la tabla; solo superusuarios y roles con BYPASSRLS
 * (mini_platform) la omiten.
 */
final class RowLevelSecurity
{
    /** Variable de sesión de PostgreSQL con el id del tenant actual. */
    public const string SETTING = 'app.current_tenant_id';

    public static function enable(string $table): void
    {
        $policy = "{$table}_tenant_isolation";

        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        DB::statement("DROP POLICY IF EXISTS {$policy} ON {$table}");
        DB::statement("CREATE POLICY {$policy} ON {$table} USING (tenant_id = app_current_tenant_id()) WITH CHECK (tenant_id = app_current_tenant_id())");
    }

    public static function disable(string $table): void
    {
        DB::statement("DROP POLICY IF EXISTS {$table}_tenant_isolation ON {$table}");
        DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
    }

    /** Valor por defecto de tenant_id: el tenant de la sesión (cubre inserts que no pasan por Eloquent). */
    public static function currentTenantDefault(): Expression
    {
        return new Expression('app_current_tenant_id()');
    }
}
