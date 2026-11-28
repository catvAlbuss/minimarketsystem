<?php

namespace App\Documents;

/**
 * Proveedor externo de consultas de documentos (json.pe en producción; uno simulado en local y tests).
 * Devuelve null si el documento no existe.
 *
 * @throws LookupUnavailable si no está configurado o no responde
 */
interface DocumentProvider
{
    public function person(string $dni): ?PersonRecord;

    public function company(string $ruc): ?CompanyRecord;
}
