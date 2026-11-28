<?php

namespace App\Documents;

/**
 * Consultas simuladas para local y tests (DOCUMENTS_DRIVER=fake). Cualquier DNI devuelve una persona de
 * prueba, salvo 00000000 (no existe); los RUC se buscan solo en el padrón.
 */
final class FakeProvider implements DocumentProvider
{
    public function name(): string
    {
        return 'fake';
    }

    public function person(string $dni): ?PersonRecord
    {
        return $dni === '00000000' ? null : new PersonRecord($dni, 'CLIENTE', "PRUEBA {$dni}");
    }

    public function company(string $ruc): ?CompanyRecord
    {
        return null;
    }
}
