<?php

namespace App\Http\Requests\Sales;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Venta en caja (POS). Solo se validan los datos que decide el cajero: precios, totales y tarifa de
 * delivery los calcula el servidor (S-H1). El permiso lo exige la ruta (permission:create sales).
 */
final class StorePosSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'id_customers' => 'required|exists:customers,id',
            // Solo lo usa un usuario global (para el personal de sucursal manda su sucursal).
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('state', 'active')],
            'igv' => 'nullable', // obsoleto: el IGV está incluido en el precio (se ignora)
            'payment_method' => 'required|in:cash,card,yape,plin',
            // Pago dividido: cuánto entra por cada medio. La suma se compara con el total en CreatePosSale.
            'payments' => 'nullable|array|min:2|max:4',
            'payments.*.method' => 'required|distinct|in:cash,card,yape,plin',
            'payments.*.amount' => 'required|numeric|decimal:0,2|min:0.01|max:10000000',
            'voucher' => 'required|in:ticket,invoice',
            'document' => 'nullable|string|max:20',
            'items' => 'required|array|min:1|max:200',
            'items.*.id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:10000',
            // Paquete (six pack, caja) de ese producto; vacío = por unidad. Precio y unidades los pone el servidor.
            'items.*.presentation_id' => 'nullable|integer',
            'customer_lat' => 'nullable|numeric|between:-90,90',
            'customer_lng' => 'nullable|numeric|between:-180,180',
            'customer_address' => 'nullable|string|max:255',
            'delivery_type' => 'nullable|in:store,delivery',
            'delivery_distance' => 'nullable|required_if:delivery_type,delivery|numeric|min:0|max:'.config('storefront.delivery.max_km'),
        ];
    }
}
