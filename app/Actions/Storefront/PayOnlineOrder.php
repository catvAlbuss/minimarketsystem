<?php

namespace App\Actions\Storefront;

use App\Models\PaymentGatewaySetting;
use App\Models\Sale;
use App\Payments\PaymentFailed;
use App\Payments\PaymentGateway;

/**
 * Cobra un pedido online recién registrado con la pasarela del minimarket (docs/14). El cargo se hace
 * fuera de la transacción del pedido (no se tiene el stock bloqueado mientras responde la pasarela).
 * Si falla, el pedido se rechaza en la misma transición atómica que devuelve su stock.
 */
final class PayOnlineOrder
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    /** @throws PaymentFailed */
    public function handle(Sale $sale, PaymentGatewaySetting $settings, string $token, string $email): Sale
    {
        $amountCents = (int) round((float) $sale->total * 100);

        try {
            $charge = $this->gateway->charge($settings, $amountCents, $token, $email, "Pedido {$sale->voucher_number}", [
                'sale_id' => $sale->id,
                'voucher' => $sale->voucher_number,
            ]);
        } catch (PaymentFailed $failed) {
            $sale->transitionTo('rejected', ['pending_activation'], [], releaseStock: true);

            throw $failed;
        }

        $sale->forceFill(['payment_reference' => $charge->reference, 'paid_at' => now()])->save();

        return $sale;
    }
}
