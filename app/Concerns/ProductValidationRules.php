<?php

namespace App\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Reglas comunes del alta y la edición de productos (antes duplicadas en ProductsController).
 */
trait ProductValidationRules
{
    use HasBranchScope;

    /**
     * Reglas de la ficha del producto; el código cambia entre alta y edición.
     *
     * @param  array<int, ValidationRule|object|string>  $codeRules
     * @return array<string, array<int, ValidationRule|object|string>>
     */
    protected function productRules(array $codeRules): array
    {
        return [
            // Categoría del catálogo del minimarket (compartida entre sucursales, ADR-010).
            'id_categories' => ['required', Rule::exists('categories', 'id')],
            'code' => $codeRules,
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'image' => ['nullable', 'image', 'max:2048'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'higher_price' => ['required', 'numeric', 'min:0'],
            // Stock en la sucursal en la que se opera (la del usuario, o la elegida por un usuario global).
            'stock' => ['required', 'integer', 'min:0'],
            'branch_id' => ['nullable', 'integer'],
            // Saldo que el usuario vio al abrir la ficha: si cambió mientras editaba (una venta), no se
            // sobrescribe con un valor viejo (revisión de seguridad de Multisede, hallazgo medio).
            'expected_stock' => ['nullable', 'integer', 'min:0'],
            'expiration_date' => ['required', 'date'],
            'promotion_discount' => ['required', 'integer', 'min:0', 'max:100'],
            'state' => ['required', 'in:active,inactive'],
        ];
    }

    /** Sucursal del stock de la ficha: la del usuario, o la que eligió un usuario global. */
    public function stockBranchId(): int
    {
        return $this->operatingBranchId($this->input('branch_id'));
    }
}
