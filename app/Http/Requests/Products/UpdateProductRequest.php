<?php

namespace App\Http\Requests\Products;

use App\Concerns\ProductValidationRules;
use App\Models\Products;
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
        Gate::authorize('update', $this->product());

        return true;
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
