<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Closure;
use Throwable;

/**
 * El minimarket (tenant) sobre el que opera la unidad de trabajo actual: petición HTTP, job o comando.
 *
 * Instancia "scoped": se reinicia entre peticiones y jobs. Se fija SOLO en el servidor (por el host de la
 * petición o por el payload del job), nunca desde un tenant_id enviado por el cliente. Cada cambio se
 * envía a la sesión de PostgreSQL (RowLevelSecurity), así la base de datos aplica el mismo tenant que la
 * aplicación cree estar usando.
 *
 * Portado de ~/hyper/apps/multifarma (ADR-002), con Tenant en lugar de Team.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    /**
     * @param  (Closure(?int): void)|null  $sync  Envía el id del tenant actual a la sesión de la base de datos.
     */
    public function __construct(private readonly ?Closure $sync = null)
    {
        //
    }

    public function set(Tenant $tenant): void
    {
        $this->apply($tenant);
    }

    public function clear(): void
    {
        $this->apply(null);
    }

    public function has(): bool
    {
        return $this->tenant !== null;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }

    /**
     * @throws MissingTenantContext
     */
    public function getOrFail(): Tenant
    {
        return $this->tenant ?? throw new MissingTenantContext;
    }

    /**
     * Ejecuta el callback dentro del tenant dado y restaura el anterior al terminar.
     * Jobs, seeders, comandos y tareas programadas fijan así su tenant.
     *
     * @template TReturn
     *
     * @param  callable(Tenant): TReturn  $callback
     * @return TReturn
     */
    public function run(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->tenant;

        if ($previous?->id === $tenant->id) {
            return $callback($tenant);
        }

        $this->apply($tenant);

        try {
            $result = $callback($tenant);
        } catch (Throwable $exception) {
            $this->restoreAfterFailure($previous);

            throw $exception;
        }

        $this->apply($previous);

        return $result;
    }

    /**
     * Tras un error de SQL la transacción queda abortada y PostgreSQL rechaza el set_config: se restaura
     * el estado en memoria sin ocultar la excepción original. Es seguro: el rollback devuelve la variable
     * de sesión al valor que tenía antes de la transacción.
     */
    private function restoreAfterFailure(?Tenant $previous): void
    {
        try {
            $this->apply($previous);
        } catch (Throwable) {
            $this->tenant = $previous;
        }
    }

    private function apply(?Tenant $tenant): void
    {
        $this->tenant = $tenant;

        if ($this->sync !== null) {
            ($this->sync)($tenant?->id);
        }

        // Spatie (modo teams): roles y permisos del minimarket actual.
        setPermissionsTeamId($tenant?->id);
    }
}
