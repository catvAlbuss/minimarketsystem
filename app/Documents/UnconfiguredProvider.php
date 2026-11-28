<?php

namespace App\Documents;

/** El plan no incluye consultas DNI y la tienda no conectó su cuenta: se registra al cliente a mano. */
final class UnconfiguredProvider implements DocumentProvider
{
    public function name(): string
    {
        return 'none';
    }

    public function person(string $dni): ?PersonRecord
    {
        throw new LookupUnavailable('Tu plan no incluye consultas DNI (Ajustes → Consultas DNI).');
    }

    public function company(string $ruc): ?CompanyRecord
    {
        throw new LookupUnavailable('Tu plan no incluye consultas DNI/RUC (Ajustes → Consultas DNI).');
    }
}
