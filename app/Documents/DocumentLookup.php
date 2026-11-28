<?php

namespace App\Documents;

use App\Models\SunatTaxpayer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Consulta de DNI y RUC para registrar clientes (docs/11 §3).
 *
 * - RUC: primero el padrón de SUNAT cargado en la base (gratis, sin red). Si el padrón todavía no se
 *   cargó nunca, se pregunta al proveedor externo.
 * - DNI: proveedor externo (json.pe). El resultado se guarda 30 días para no pagar dos veces el mismo
 *   DNI; un "no existe" se guarda 1 día. La clave del caché es un hash, no el DNI.
 */
final class DocumentLookup
{
    private const PERSON_TTL_DAYS = 30;

    private const MISSING_TTL_HOURS = 24;

    public function __construct(private readonly DocumentProvider $provider) {}

    /** @throws LookupUnavailable */
    public function person(string $dni): ?PersonRecord
    {
        $key = 'documents:dni:'.hash('sha256', $dni);
        $cached = Cache::get($key);
        if ($cached === false) {
            return null;
        }
        if (is_array($cached)) {
            return PersonRecord::fromArray($cached);
        }

        $person = $this->provider->person($dni);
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

        return $this->provider->company($ruc);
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
}
