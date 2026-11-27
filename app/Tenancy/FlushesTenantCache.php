<?php

namespace App\Tenancy;

/**
 * Para modelos cuyos datos se cachean con TenantCache: al guardar, borrar o restaurar un registro se
 * sube la versión de las áreas declaradas en TENANT_CACHE_AREAS (p. ej. ['catalog']).
 *
 * No cubre cambios hechos con consultas directas (el stock lo actualiza StockLedger con UPDATE en
 * lote): por eso lo que depende del stock se cachea solo segundos y el servidor lo revalida al cobrar.
 */
trait FlushesTenantCache
{
    protected static function bootFlushesTenantCache(): void
    {
        $flush = static function (): void {
            foreach (static::TENANT_CACHE_AREAS as $area) {
                app(TenantCache::class)->bump($area);
            }
        };

        static::saved($flush);
        static::deleted($flush);

        if (method_exists(static::class, 'restored')) {
            static::restored($flush);
        }
    }
}
