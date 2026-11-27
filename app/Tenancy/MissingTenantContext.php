<?php

namespace App\Tenancy;

use LogicException;

final class MissingTenantContext extends LogicException
{
    public function __construct()
    {
        parent::__construct('No hay un minimarket (tenant) en el contexto. Fíjalo con TenantContext antes de ejecutar código multi-tenant.');
    }
}
