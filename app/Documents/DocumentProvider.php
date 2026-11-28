<?php

namespace App\Documents;

/**
 * Proveedor externo de consultas de documentos: json.pe o apisperu con la cuenta del minimarket (uno
 * simulado en local y tests). Devuelve null si el documento no existe.
 *
 * @throws LookupUnavailable si no está configurado o no responde
 */
interface DocumentProvider
{
    /** Clave del proveedor para contar el consumo (jsonpe, apisperu, fake). */
    public function name(): string;

    public function person(string $dni): ?PersonRecord;

    public function company(string $ruc): ?CompanyRecord;
}
