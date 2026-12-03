<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\TenantDomain;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Agrega un dominio (o la IP de la PC en la red de la tienda) a un minimarket ya creado. Lo usa
 * scripts/tienda/instalar.sh cuando cambia la IP de la PC. Un dominio de otro minimarket nunca se mueve.
 */
#[Signature('tenants:add-domain {slug : Identificador del minimarket} {domain : Dominio o IP, sin https:// ni puerto}')]
#[Description('Agrega un dominio o una IP de red local a un minimarket existente')]
class AddTenantDomain extends Command
{
    public function handle(): int
    {
        $tenant = Tenant::query()->where('slug', $this->argument('slug'))->first();
        if ($tenant === null) {
            $this->error('No existe un minimarket con ese identificador.');

            return self::FAILURE;
        }

        $domain = strtolower(trim((string) $this->argument('domain')));
        if (! preg_match('/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?$/', $domain)) {
            $this->error('Escribe solo el dominio o la IP, sin https:// ni puerto (por ejemplo 192.168.1.50).');

            return self::FAILURE;
        }

        $current = TenantDomain::query()->where('domain', $domain)->first();
        if ($current !== null && $current->tenant_id !== $tenant->id) {
            $this->error("{$domain} ya pertenece a otro minimarket.");

            return self::FAILURE;
        }

        $current ?? $tenant->domains()->create(['domain' => $domain, 'is_primary' => false]);
        $this->info("«{$tenant->name}» responde en {$domain}.");

        return self::SUCCESS;
    }
}
