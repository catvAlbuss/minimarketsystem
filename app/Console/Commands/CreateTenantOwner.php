<?php

namespace App\Console\Commands;

use App\Actions\Tenancy\CreateTenant;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('tenants:create-owner {slug : Identificador del minimarket} {email} {--name=Dueño}')]
#[Description('Crea el dueño (rol root) de un minimarket ya creado, con una contraseña aleatoria que se muestra una sola vez')]
class CreateTenantOwner extends Command
{
    public function handle(CreateTenant $createTenant, TenantContext $context): int
    {
        $tenant = Tenant::query()->where('slug', $this->argument('slug'))->first();
        if ($tenant === null) {
            $this->error('No existe un minimarket con ese identificador.');

            return self::FAILURE;
        }

        $email = Str::lower((string) $this->argument('email'));
        $password = Str::password(16);

        $created = $context->run($tenant, function () use ($createTenant, $email, $password): bool {
            if (User::query()->where('email', $email)->exists()) {
                return false;
            }

            $createTenant->createOwner(['name' => (string) $this->option('name'), 'email' => $email, 'password' => $password]);

            return true;
        });

        if (! $created) {
            $this->error('Ese correo ya tiene una cuenta en este minimarket.');

            return self::FAILURE;
        }

        $this->info("Dueño de «{$tenant->name}» creado. Contraseña (guárdala ahora, no se vuelve a mostrar):");
        $this->line($password);

        return self::SUCCESS;
    }
}
