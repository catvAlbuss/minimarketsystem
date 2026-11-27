<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** Administrador de la plataforma Hyper (panel admin.*). No pertenece a ningún minimarket. */
class PlatformUser extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean'];
    }
}
