<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

class SaleDetail extends Model
{
    // Pertenece a un minimarket: scope por tenant + tenant_id desde el contexto (RLS en la base).
    use BelongsToTenant;

    protected $fillable = [
        'id_sales',
        'id_products',
        'quantity',
        'discount',
        'sub_total',
        'product_name',
        'unit_cost',
    ];

    /**
     * Inserta las líneas de una venta en una sola sentencia (caja y pedidos online, Fase 2.4).
     *
     * @param  list<array{product: Products, quantity: int, discount: float, sub_total: float}>  $lines
     */
    public static function insertLines(Sale $sale, array $lines): void
    {
        $tenantId = app(TenantContext::class)->getOrFail()->id;
        $now = now();

        static::query()->insert(array_map(fn (array $line) => [
            'tenant_id' => $tenantId,
            'id_sales' => $sale->id,
            'id_products' => $line['product']->id,
            'quantity' => $line['quantity'],
            'discount' => $line['discount'],
            'sub_total' => $line['sub_total'],
            // Nombre y costo al momento de vender: el reporte de ganancias no cambia si luego se edita la ficha.
            'product_name' => $line['product']->name,
            'unit_cost' => (float) $line['product']->cost_price,
            'created_at' => $now,
            'updated_at' => $now,
        ], $lines));
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class, 'id_sales');
    }

    public function product()
    {
        return $this->belongsTo(Products::class, 'id_products')->withTrashed();
    }
}
