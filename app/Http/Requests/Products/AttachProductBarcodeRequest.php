<?php

namespace App\Http\Requests\Products;

use App\Concerns\ProductValidationRules;
use App\Models\Products;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * «Es otro sabor de…» (docs/04 §10): un código nuevo pasa a cobrarse como un producto que ya existe. Es un
 * cambio del catálogo compartido: mismo permiso que editar la ficha (ProductsPolicy@update).
 */
final class AttachProductBarcodeRequest extends FormRequest
{
    use ProductValidationRules;

    private ?Products $product = null;

    public function authorize(): bool
    {
        Gate::authorize('update', $this->product());

        return true;
    }

    /** @return array<string, array<int, ValidationRule|object|string>> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32', $this->barcodeRule()],
            'label' => ['nullable', 'string', 'max:40'],
            'units_per_pack' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    /** El producto de la ruta (products/{product}/barcodes). */
    public function product(): Products
    {
        return $this->product ??= Products::query()->findOrFail($this->route('product'));
    }
}
