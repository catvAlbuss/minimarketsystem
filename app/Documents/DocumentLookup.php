<?php

namespace App\Documents;

use App\Models\SunatTaxpayer;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Consulta de DNI y RUC para registrar clientes (docs/11 §3).
 *
 * - RUC: primero el padrón de SUNAT cargado en la base (gratis, sin red). Si el padrón todavía no se
 *   cargó nunca, se pregunta al proveedor del minimarket.
 * - DNI: el proveedor que conectó el minimarket (json.pe o apisperu, con su propia cuenta). El resultado
 *   se guarda 30 días en el caché DE ESE minimarket (un "no existe", 1 día): un dato que pagó una tienda
 *   no se reparte a otra. La clave es un hash, no el DNI.
 * - Cada consulta que sale a internet suma al consumo del mes (`document_lookup_usage`).
 */
final class DocumentLookup
{
    private const PERSON_TTL_DAYS = 30;

    private const MISSING_TTL_HOURS = 24;

    public function __construct(private readonly DocumentProvider $provider, private readonly TenantContext $tenants) {}

    /** @throws LookupUnavailable */
    public function person(string $dni): ?PersonRecord
    {
        $key = 't'.$this->tenants->id().':documents:dni:'.hash('sha256', $dni);
        $cached = Cache::get($key);
        if ($cached === false || is_array($cached)) {
            $this->count(cacheHit: true);

            return is_array($cached) ? PersonRecord::fromArray($cached) : null;
        }

        $person = $this->provider->person($dni);
        $this->count(cacheHit: false);
        $person === null
            ? Cache::put($key, false, now()->addHours(self::MISSING_TTL_HOURS))
            : Cache::put($key, $person->toArray(), now()->addDays(self::PERSON_TTL_DAYS));

        return $person;
    }

    /** @throws LookupUnavailable solo si el padrón está vacío y el proveedor no responde */
    public function company(string $ruc): ?CompanyRecord
    {
        if (! Ruc::isValid($ruc)) {
            return null;
        }

        $local = $this->fromPadron($ruc);
        if ($local !== null || $this->padronLoaded()) {
            return $local;
        }

        $company = $this->provider->company($ruc);
        $this->count(cacheHit: false);

        return $company;
    }

    /** Solo el padrón local (sin red ni costo): para la tienda online y la validación del checkout. */
    public function fromPadron(string $ruc): ?CompanyRecord
    {
        return SunatTaxpayer::query()->find($ruc)?->toRecord();
    }

    public function padronLoaded(): bool
    {
        return Cache::remember('documents:padron-loaded', now()->addMinutes(10),
            fn (): bool => DB::table('sunat_padron_imports')->where('status', 'done')->exists());
    }

    /** Consumo del mes del minimarket actual (RLS fija el tenant; el tenant_id lo pone la base). */
    private function count(bool $cacheHit): void
    {
        if ($this->tenants->id() === null) {
            return;
        }

        $column = $cacheHit ? 'cache_hits' : 'queries';
        DB::statement(<<<SQL
            INSERT INTO document_lookup_usage (period, provider, {$column}, created_at, updated_at)
            VALUES (?, ?, 1, now(), now())
            ON CONFLICT (tenant_id, period, provider)
            DO UPDATE SET {$column} = document_lookup_usage.{$column} + 1, updated_at = now()
            SQL, [now('America/Lima')->format('Y-m'), $this->provider->name()]);
    }
}
