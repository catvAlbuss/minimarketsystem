<?php

namespace App\Console\Commands;

use App\Models\PlatformUser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('platform:create-admin {email} {--name=Administrador}')]
#[Description('Crea un administrador del panel de plataforma con una contraseña aleatoria (se muestra una sola vez)')]
class CreatePlatformAdmin extends Command
{
    public function handle(): int
    {
        if (PlatformUser::query()->where('email', $this->argument('email'))->exists()) {
            $this->error('Ya existe un administrador con ese correo.');

            return self::FAILURE;
        }

        $password = Str::password(20);
        PlatformUser::query()->create(['name' => $this->option('name'), 'email' => $this->argument('email'), 'password' => $password]);

        $this->info('Administrador creado. Contraseña (guárdala ahora, no se vuelve a mostrar):');
        $this->line($password);

        return self::SUCCESS;
    }
}
