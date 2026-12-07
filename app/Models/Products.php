<?php

namespace App\Models;

use App\Support\Barcode;
use App\Support\Pricing;
use App\Tenancy\BelongsToTenant;
use App\Tenancy\FlushesTenantCache;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        'expiration_date',
        'promotion_discount',
        'state',
        'cost_price',
        'tax_affectation',
        'unit_code',
        'icbper',
        'low_stock_at',
        // Bebida alcohólica: mayoría de edad online, horario del distrito y ley seca (docs/04 §12).
        'is_alcoholic',
    ];

    /** Precio final al público: IGV incluido y promoción aplicada (App\Support\Pricing). */
    protected function casts(): array
    {
        return ['stock' => 'integer', 'low_stock_at' => 'integer', 'is_alcoholic' => 'boolean'];
    }

    protected function finalPrice(): Attribute
    {
        return Attribute::get(fn () => Pricing::finalUnitPrice($this));
    }

    /**
     * Paquetes que ofrece la caja (docs/04 §11) con el precio que cobrará el servidor. Requiere la
     * relación presentations cargada; si no, no hay paquetes que ofrecer.
     */
    protected function salePresentations(): Attribute
    {
        return Attribute::get(fn (): array => $this->relationLoaded('presentations')
            ? $this->presentations->map(fn (ProductBarcode $presentation): array => [
                'id' => $presentation->id,
                'name' => $presentation->presentationName(),
                'units' => $presentation->units_per_pack,
                'price' => Pricing::presentationPrice($this, $presentation),
            ])->values()->all()
            : []);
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

    /**
     * Solo los productos que maneja la sucursal (tienen su fila de stock, aunque esté en 0). Usa el
     * índice único (branch_id, product_id).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function carriedBy(Builder $query, int $branchId): void
    {
        $query->whereExists(fn ($exists) => $exists->from('inventory_stocks')
            ->whereColumn('inventory_stocks.product_id', 'products.id')
            ->where('inventory_stocks.branch_id', $branchId));
    }

    /**
     * Agrega la columna "stock" con el saldo en la sucursal (0 si no lo maneja). Mantiene el nombre de
     * siempre para las pantallas y la API.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withBranchStock(Builder $query, int $branchId): void
    {
        // RLS limita la subconsulta al minimarket actual; el índice único (branch_id, product_id) la resuelve.
        $this->selectAllColumnsUnlessChosen($query);
        $query->selectRaw('COALESCE((SELECT quantity FROM inventory_stocks WHERE inventory_stocks.product_id = products.id AND inventory_stocks.branch_id = ?), 0) AS stock', [$branchId]);
    }

    /** Productos de la sucursal con su saldo en ella. @param  Builder<self>  $query */
    #[Scope]
    protected function inBranch(Builder $query, int $branchId): void
    {
        $query->carriedBy($branchId)->withBranchStock($branchId);
    }

    /**
     * Agrega "stock" con la suma de todas las sucursales (vista global del catálogo).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withTotalStock(Builder $query): void
    {
        $this->selectAllColumnsUnlessChosen($query);
        $query->selectRaw('COALESCE((SELECT SUM(quantity) FROM inventory_stocks WHERE inventory_stocks.product_id = products.id), 0) AS stock');
    }

    /**
     * Con stock disponible: en la sucursal dada o, sin sucursal, en alguna sucursal activa (tienda online).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function availableIn(Builder $query, ?int $branchId): void
    {
        $query->whereExists(fn ($exists) => $exists->from('inventory_stocks')
            ->whereColumn('inventory_stocks.product_id', 'products.id')
            ->where('inventory_stocks.quantity', '>', 0)
            ->when(
                $branchId !== null,
                fn ($q) => $q->where('inventory_stocks.branch_id', $branchId),
                fn ($q) => $q->whereIn('inventory_stocks.branch_id', Branch::query()->where('state', 'active')->select('id')),
            ));
    }

    /**
     * selectRaw() sobre una consulta sin columnas elegidas dejaría solo la columna agregada: primero se
     * eligen todas las del producto.
     *
     * @param  Builder<self>  $query
     */
    private function selectAllColumnsUnlessChosen(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('products.*');
        }
    }

    /** Saldo en una sucursal (0 si no lo maneja). */
    public function stockIn(int $branchId): int
    {
        return (int) $this->inventoryStocks()->where('branch_id', $branchId)->value('quantity');
    }

    /**
     * Reemplaza los códigos de barras adicionales del producto.
     *
     * @param  list<array{barcode: string, units_per_pack: int|string}>  $barcodes
     */
    public function syncBarcodes(array $barcodes): void
    {
        $this->barcodes()->delete();
        foreach ($barcodes as $barcode) {
            $this->barcodes()->create([
                'barcode' => filled($barcode['barcode'] ?? null) ? Barcode::normalize($barcode['barcode']) : null,
                'price' => (int) $barcode['units_per_pack'] > 1 && filled($barcode['price'] ?? null) ? round((float) $barcode['price'], 2) : null,
                'units_per_pack' => (int) $barcode['units_per_pack'],
                'label' => filled($barcode['label'] ?? null) ? trim((string) $barcode['label']) : null,
            ]);
        }
    }

    /**
     * Presentaciones de venta (docs/04 §11): paquetes con más de una unidad, con su precio.
     *
     * @return HasMany<ProductBarcode, $this>
     */
    public function presentations(): HasMany
    {
        return $this->hasMany(ProductBarcode::class, 'product_id')->where('units_per_pack', '>', 1)->orderBy('units_per_pack');
    }

    /** @return HasMany<ProductBarcode, $this> */
    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class, 'product_id');
    }

    /** @return HasMany<InventoryStock, $this> */
    public function inventoryStocks(): HasMany
    {
        return $this->hasMany(InventoryStock::class, 'product_id');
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
