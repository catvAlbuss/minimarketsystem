<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Plan comercial (docs/09-planes-y-monetizacion.md). Tabla de plataforma. */
class Plan extends Model
{
    protected $fillable = ['code', 'name', 'billing_cycle', 'price_cents', 'currency', 'limits', 'features', 'is_public', 'is_active'];

    protected function casts(): array
    {
        return ['limits' => 'array', 'features' => 'array', 'is_public' => 'boolean', 'is_active' => 'boolean'];
    }

    public function periodMonths(): int
    {
        return $this->billing_cycle === 'annual' ? 12 : 1;
    }
}
