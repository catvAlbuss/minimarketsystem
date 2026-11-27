<?php

namespace App\Models;

use App\Support\Pricing;
use App\Tenancy\BelongsToTenant;
use App\Tenancy\FlushesTenantCache;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Products extends Model
{
    // Pertenece a un minimarket: scope por tenant + tenant_id desde el contexto (RLS en la base).
    use BelongsToTenant;

    // Lo cacheado con TenantCache de estas áreas se invalida al cambiar un registro (Fase 2.4).
    use FlushesTenantCache;

    /** @var list<string> */
    public const TENANT_CACHE_AREAS = ['catalog'];

    // Soft delete: el historial de ventas y compras sigue apuntando a este registro (S-H10).
    use SoftDeletes;

    protected $fillable = [
        'id_categories',
        'code',
        'name',
        'description',
        'image',
        'unit_price',
        'higher_price',
        'stock',
        'expiration_date',
        'promotion_discount',
        'state',
    ];

    /** Precio final al público: IGV incluido y promoción aplicada (App\Support\Pricing). */
    protected function finalPrice(): Attribute
    {
        return Attribute::get(fn () => Pricing::finalUnitPrice($this));
    }

    /**
     * Búsqueda del catálogo (caja, inventario y tienda online): nombre y descripción sin distinguir
     * mayúsculas ni tildes, y código. Los comodines que escribe el usuario (% y _) se buscan literales.
     * Recorre el catálogo del minimarket (ADR-009): para el código exacto, where('code', …) usa el índice único.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term, bool $includeDescription = true): void
    {
        $pattern = '%'.addcslashes($term, '\\%_').'%';

        $query->where(function (Builder $where) use ($pattern, $includeDescription) {
            $where->whereRaw('app_unaccent(name) ILIKE app_unaccent(?)', [$pattern])
                ->orWhere('code', 'ilike', $pattern)
                ->when($includeDescription, fn (Builder $q) => $q->orWhereRaw('app_unaccent(description) ILIKE app_unaccent(?)', [$pattern]));
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'id_categories');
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

    public function imagePathForDeletion(): ?string
    {
        $raw = $this->getRawOriginal('image');
        if (! $raw) {
            return null;
        }

        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://') || str_contains($raw, '/storage/')) {
            $path = parse_url($raw, PHP_URL_PATH) ?? '';

            return $path ? ltrim(str_replace('/storage/', '', $path), '/') : null;
        }

        return ltrim($raw, '/');
    }
}
