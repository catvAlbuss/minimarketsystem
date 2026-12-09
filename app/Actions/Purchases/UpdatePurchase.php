<?php

namespace App\Actions\Purchases;

use App\Models\Buy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edita una compra; marcarla como entregada recibe su mercadería (ReceivePurchase).
 */
final class UpdatePurchase
{
    public function __construct(private readonly ReceivePurchase $receivePurchase)
    {
        //
    }

    /**
     * @param  array<string, mixed>  $data  datos validados por UpdatePurchaseRequest
     *
     * @throws ValidationException si la compra ya se recibió y se intenta sacarla de "entregada"
     */
    public function handle(Buy $buy, array $data): Buy
    {
        // Una compra recibida ya sumó su stock: no vuelve a "pendiente" ni se cancela (se corrige con un ajuste).
        if ($buy->received_at !== null && $data['payment_status'] !== 'delivered') {
            throw ValidationException::withMessages([
                'payment_status' => 'Esta compra ya se recibió y su mercadería entró al stock. Para corregirla, registra un ajuste de inventario.',
            ]);
        }

        DB::transaction(function () use ($buy, $data): void {
            $buy->update([
                'id_provider' => array_key_exists('id_provider', $data) ? $data['id_provider'] : $buy->id_provider,
                'total' => $data['total'],
                'payment_method' => $data['payment_method'],
                'payment_status' => $data['payment_status'],
                // Antes se validaban pero no se guardaban.
                'voucher_number' => $data['voucher_number'] ?? $buy->voucher_number,
                'date_time' => $data['date_time'] ?? $buy->date_time,
            ]);

            if ($data['payment_status'] === 'delivered') {
                $this->receivePurchase->handle($buy);
            }
        });

        return $buy;
    }
}
