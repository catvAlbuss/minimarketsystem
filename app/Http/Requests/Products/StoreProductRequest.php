<?php

namespace App\Http\Requests\Products;

use App\Concerns\ProductValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Alta de producto. El permiso lo exige la ruta (permission:create products). */
final class StoreProductRequest extends FormRequest
{
    use ProductValidationRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, ValidationRule|object|string>>
     */
    public function rules(): array
    {
        return $this->productRules(['required', 'string', 'max:100', 'unique:products,code']);
    }
}
