<?php

namespace App\Console\Commands;

use App\Actions\Tenancy\CreateTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('tenants:create {slug : Identificador (subdominio)} {name : Nombre comercial} {--domain=* : Dominio propio adicional}')]
#[Description('Da de alta un minimarket con su sucursal por defecto y sus datos de sistema')]
class CreateTenantCommand extends Command
{
    public function handle(CreateTenant $createTenant): int
    {
        try {
            $tenant = $createTenant->handle($this->argument('slug'), $this->argument('name'), $this->option('domain'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Minimarket «{$tenant->name}» creado: https://{$tenant->slug}.".config('tenancy.base_domain'));
        $this->line("Crea su dueño con: php artisan tenants:create-owner {$tenant->slug} correo@dominio");

        return self::SUCCESS;
    }
}
