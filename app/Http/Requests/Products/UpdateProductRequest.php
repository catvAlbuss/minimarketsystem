<?php

namespace App\Http\Requests\Products;

use App\Concerns\ProductValidationRules;
use App\Models\Products;
use App\Support\Barcode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Edición de producto. Mismo orden que antes en el controlador: producto inexistente → 404,
 * sin permiso sobre él (ProductsPolicy@update) → 403, y recién entonces la validación.
 */
final class UpdateProductRequest extends FormRequest
{
    use ProductValidationRules;

    private ?Products $product = null;

    public function authorize(): bool
    {
        // El personal de una sucursal que maneja el producto puede ajustar su stock; cambiar la ficha del
        // catálogo se comprueba aparte (passedValidation), porque afecta a todas las sucursales.
        Gate::authorize('adjustStock', $this->product());

        return true;
    }

    /** Ficha del catálogo (precio, descuento, estado…): solo si la política lo permite (ADR-010). */
    protected function passedValidation(): void
    {
        if ($this->changesCatalog()) {
            Gate::authorize('update', $this->product());
        }
    }

    /** ¿Cambia algún dato compartido del catálogo, o solo el stock de la sucursal? */
    public function changesCatalog(): bool
    {
        $product = $this->product();
        if ($this->hasFile('image')) {
            return true;
        }

        $current = [
            'id_categories' => (string) $product->id_categories,
            'code' => (string) $product->code,
            'name' => (string) $product->name,
            'description' => (string) $product->description,
            'unit_price' => (float) $product->unit_price,
            'higher_price' => (float) $product->higher_price,
            'expiration_date' => substr((string) $product->expiration_date, 0, 10),
            'promotion_discount' => (int) $product->promotion_discount,
            'state' => (string) $product->state,
        ];
        $sent = [
            'id_categories' => (string) $this->input('id_categories'),
            'code' => (string) ($this->input('code') ?? $product->code),
            'name' => (string) $this->input('name'),
            'description' => (string) $this->input('description'),
            'unit_price' => (float) $this->input('unit_price'),
            'higher_price' => (float) $this->input('higher_price'),
            'expiration_date' => substr((string) $this->input('expiration_date'), 0, 10),
            'promotion_discount' => (int) $this->input('promotion_discount'),
            'state' => (string) $this->input('state'),
        ];

        if ($this->has('barcodes')) {
            $currentCodes = $product->barcodes()->get(['barcode', 'units_per_pack'])
                ->map(fn ($b) => $b->barcode.'x'.$b->units_per_pack)->sort()->values()->all();
            $sentCodes = collect($this->input('barcodes', []))
                ->map(fn ($b) => Barcode::normalize((string) ($b['barcode'] ?? '')).'x'.(int) ($b['units_per_pack'] ?? 1))->sort()->values()->all();
            if ($currentCodes !== $sentCodes) {
                return true;
            }
        }

        return $current !== $sent;
    }

    /**
     * @return array<string, array<int, ValidationRule|object|string>>
     */
    public function rules(): array
    {
        return $this->productRules(['nullable', 'string', 'max:100', Rule::unique('products', 'code')->ignore($this->product()->id)]);
    }

    /** El producto de la ruta (products/{product}). */
    public function product(): Products
    {
        return $this->product ??= Products::query()->findOrFail($this->route('product'));
    }
}
