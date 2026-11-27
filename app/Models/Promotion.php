<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use App\Tenancy\FlushesTenantCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Promotion extends Model
{
    // Pertenece a un minimarket: scope por tenant + tenant_id desde el contexto (RLS en la base).
    use BelongsToTenant;

    // Lo cacheado con TenantCache de estas áreas se invalida al cambiar un registro (Fase 2.4).
    use FlushesTenantCache;

    /** @var list<string> */
    public const TENANT_CACHE_AREAS = ['catalog'];

    protected $fillable = [
        'branch_id',
        'id_products',
        'name_promotion',
        'image',
        'price',
        'state',
    ];

    public function products(): BelongsTo
    {
        return $this->belongsTo(Products::class, 'id_products');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Products::class, 'id_products');
    }

    /** Sucursal de la promoción (ADR-010: columna propia; antes se deducía de la categoría del producto). */
    public function branchId(): ?int
    {
        return $this->branch_id === null ? null : (int) $this->branch_id;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Las promociones se guardan como una fila por producto agrupadas por nombre. El grupo es
     * nombre + sucursal: antes editar o borrar "2x1" afectaba a todas las sucursales.
     */
    public function scopeGroup(Builder $query, string $name, ?int $branchId): Builder
    {
        return $query->where('name_promotion', $name)
            ->where('branch_id', $branchId);
    }

    public function getImageAttribute(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        if (str_starts_with($value, '/storage/')) {
            return $value;
        }

        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            $path = parse_url($value, PHP_URL_PATH) ?? '';
            if ($path && str_starts_with($path, '/storage/')) {
                return $path;
            }

            return $value;
        }

        $relative = ltrim(str_replace('\\', '/', $value), '/');

        if (str_starts_with($relative, 'public/')) {
            $relative = ltrim(substr($relative, 7), '/');
        }

        if (str_starts_with($relative, 'storage/')) {
            return '/'.$relative;
        }

        return '/storage/'.$relative;
    }
}
