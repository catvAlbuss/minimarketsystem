<?php

namespace App\Documents;

/** El minimarket aún no conectó su cuenta de consultas: se registra al cliente a mano. */
final class UnconfiguredProvider implements DocumentProvider
{
    public function name(): string
    {
        return 'none';
    }

    public function person(string $dni): ?PersonRecord
    {
        throw new LookupUnavailable('La consulta de DNI no está conectada (Ajustes → Consultas DNI).');
    }

    public function company(string $ruc): ?CompanyRecord
    {
        throw new LookupUnavailable('La consulta de DNI/RUC no está conectada (Ajustes → Consultas DNI).');
    }
}
