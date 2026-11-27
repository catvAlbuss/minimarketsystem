<?php

namespace App\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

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
            // La categoría (también la nueva, al editar) debe ser de la sucursal del usuario (S-M2).
            'id_categories' => ['required', $this->categoryInScopeRule()],
            'code' => $codeRules,
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'image' => ['nullable', 'image', 'max:2048'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'higher_price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'expiration_date' => ['required', 'date'],
            'promotion_discount' => ['required', 'integer', 'min:0', 'max:100'],
            'state' => ['required', 'in:active,inactive'],
        ];
    }

    /** Categoría existente y, para usuarios no globales, de su propia sucursal. */
    protected function categoryInScopeRule(): Exists
    {
        return Rule::exists('categories', 'id')
            ->when(! $this->isGlobalUser(), fn (Exists $rule) => $rule->where('id_branches', $this->currentBranchId()));
    }
}
