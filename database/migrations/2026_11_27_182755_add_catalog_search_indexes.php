<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fase 2.4 (docs/08-rendimiento.md): el catálogo debe responder igual con 5 000 productos que con 10.
 *
 * - Búsqueda sin tildes ("azucar" encuentra "Azúcar") con app_unaccent().
 *   Sin índices de trigramas: bajo RLS el planificador no puede usarlos, porque ILIKE no es LEAKPROOF
 *   (medido con 50 000 productos; ver docs/08-rendimiento.md, ADR-009). El costo de buscar depende del
 *   catálogo de cada minimarket, no del total: el filtro por tenant_id usa su índice primero.
 * - Claves foráneas sin índice: PostgreSQL no las indexa solo, y cada join o borrado protegido
 *   recorría la tabla entera.
 * - (tenant_id, name): la caja y la tienda listan ordenado por nombre con LIMIT.
 *
 * unaccent la crea el superusuario en docker/postgres/initdb (las migraciones corren como mini_owner).
 * La función envoltorio es IMMUTABLE para poder indexarla; fija el diccionario por
 * nombre calificado para que no dependa del search_path.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const FOREIGN_KEYS = [
        'products' => ['id_categories'],
        'sales' => ['id_customers', 'id_users'],
        'sale_details' => ['id_sales', 'id_products'],
        'buy_details' => ['id_buys', 'id_products'],
        'promotions' => ['id_products'],
        'providers' => ['id_products'],
    ];

    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_unaccent(text) RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
            AS $$ SELECT public.unaccent('public.unaccent'::regdictionary, $1) $$
        SQL);

        DB::statement('CREATE INDEX products_tenant_id_name_index ON products (tenant_id, name)');

        foreach (self::FOREIGN_KEYS as $table => $columns) {
            foreach ($columns as $column) {
                DB::statement("CREATE INDEX {$table}_{$column}_index ON {$table} ({$column})");
            }
        }
    }

    public function down(): void
    {
        foreach (self::FOREIGN_KEYS as $table => $columns) {
            foreach ($columns as $column) {
                DB::statement("DROP INDEX IF EXISTS {$table}_{$column}_index");
            }
        }

        DB::statement('DROP INDEX IF EXISTS products_tenant_id_name_index');

        DB::statement('DROP FUNCTION IF EXISTS app_unaccent(text)');
    }
};
