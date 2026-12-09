<?php

namespace App\Http\Requests\Purchases;

use App\Models\Buy;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Edición de una compra. Mismo orden que antes en el controlador: compra inexistente → 404,
 * sin permiso sobre ella (BuyPolicy@update) → 403, y recién entonces la validación.
 */
final class UpdatePurchaseRequest extends FormRequest
{
    private ?Buy $buy = null;

    public function authorize(): bool
    {
        Gate::authorize('update', $this->buy());

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Opcional: «Llegó mercadería» registra compras directas sin proveedor (docs/04 §14).
            'id_provider' => 'nullable|exists:providers,id',
            'voucher_number' => 'nullable|string|max:255|unique:buys,voucher_number,'.$this->buy()->id,
            'total' => 'required|numeric|min:0',
            'payment_method' => 'required|in:cash,card,yape,plin',
            'payment_status' => 'required|in:cancelled,pending,delivered',
            'date_time' => 'nullable|date',
        ];
    }

    /** La compra de la ruta (buys/{buy}). */
    public function buy(): Buy
    {
        return $this->buy ??= Buy::query()->findOrFail($this->route('buy'));
    }
}
