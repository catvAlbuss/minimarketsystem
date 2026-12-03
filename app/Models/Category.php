<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use App\Tenancy\FlushesTenantCache;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    // Pertenece a un minimarket: scope por tenant + tenant_id desde el contexto (RLS en la base).
    use BelongsToTenant;

    // Lo cacheado con TenantCache de estas áreas se invalida al cambiar un registro (Fase 2.4).
    use FlushesTenantCache;

    /** @var list<string> */
    public const TENANT_CACHE_AREAS = ['catalog'];

    use HasFactory;

    protected $fillable = [
        'name',
        'description',
    ];

    /** Categoría por defecto del minimarket actual: la de los productos dados de alta sin elegir una. */
    public static function general(): self
    {
        return self::query()->firstOrCreate(['name' => 'General'], ['description' => 'Productos sin categoría']);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Products::class, 'id_categories');
    }
}
