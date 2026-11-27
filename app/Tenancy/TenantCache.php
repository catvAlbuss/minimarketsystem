<?php

namespace App\Tenancy;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Caché con datos de un minimarket (Fase 2.4). Toda clave lleva el id del minimarket del contexto, así
 * que un minimarket nunca lee lo cacheado por otro; sin minimarket en el contexto lanza excepción
 * (falla cerrado, igual que RLS).
 *
 * Invalidación por versión: cada área ("catalog", "branches", "dashboard"…) tiene un número de
 * versión que forma parte de la clave. Subirlo deja huérfanas todas las claves viejas del área (Redis
 * las expira por TTL), sin buscar ni borrar claves. La versión se sube después del COMMIT: si no, una
 * lectura concurrente podría guardar datos viejos bajo la versión nueva.
 *
 * Guarda arreglos y escalares, nunca modelos Eloquent.
 */
final class TenantCache
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $callback
     * @return TValue
     */
    public function remember(string $area, string $key, int $seconds, Closure $callback): mixed
    {
        $tenantId = $this->context->getOrFail()->id;

        return $this->store()->remember("t{$tenantId}:{$area}:v{$this->version($tenantId, $area)}:{$key}", $seconds, $callback);
    }

    /** Invalida todo lo cacheado de un área del minimarket actual (al confirmar la transacción). */
    public function bump(string $area): void
    {
        $tenantId = $this->context->id();
        if ($tenantId === null) {
            return; // sin minimarket no hay nada suyo cacheado
        }

        DB::afterCommit(fn () => $this->store()->increment("t{$tenantId}:{$area}:ver"));
    }

    private function version(int $tenantId, string $area): int
    {
        return (int) ($this->store()->get("t{$tenantId}:{$area}:ver") ?? 0);
    }

    private function store(): Repository
    {
        return Cache::store();
    }
}
