<?php

namespace App\Documents;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Consultas DNI incluidas en el plan: usa la cuenta de Hyper en APIsPERU (el token nunca sale del
 * servidor) hasta el cupo mensual del contrato (limits.dni_lookups). Las búsquedas que salen del caché no
 * descuentan. Al agotarse, la caja sigue y el nombre se escribe a mano.
 */
final class IncludedLookupProvider implements DocumentProvider
{
    public const NAME = 'hyper';

    public function __construct(private readonly DocumentProvider $inner, private readonly ?int $quota) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function person(string $dni): ?PersonRecord
    {
        $this->ensureQuota();

        return $this->inner->person($dni);
    }

    public function company(string $ruc): ?CompanyRecord
    {
        $this->ensureQuota();

        return $this->inner->company($ruc);
    }

    /** Consultas del plan ya usadas este mes en el minimarket actual (RLS). */
    public static function usedThisMonth(): int
    {
        return (int) DB::table('document_lookup_usage')
            ->where('period', now('America/Lima')->format('Y-m'))
            ->where('provider', self::NAME)
            ->value('queries');
    }

    private function ensureQuota(): void
    {
        if ($this->quota === null || self::usedThisMonth() < $this->quota) {
            return;
        }

        $renews = Carbon::now('America/Lima')->locale('es')->startOfMonth()->addMonth()->translatedFormat('j \d\e F');

        throw new LookupUnavailable("Ya usaste las {$this->quota} consultas DNI de tu plan este mes (se renuevan el {$renews}).");
    }
}
