<?php

namespace App\Payments;

use App\Models\PaymentGatewaySetting;

/**
 * Cobro con tarjeta o Yape a través de la pasarela del minimarket (docs/14). El navegador solo envía un
 * token de la pasarela (nunca datos de tarjeta); el monto lo decide el servidor.
 */
interface PaymentGateway
{
    /**
     * @param  int  $amountCents  monto en céntimos (S/ 12.50 = 1250)
     * @param  array<string, scalar>  $metadata
     *
     * @throws PaymentFailed si la pasarela rechaza el cargo o no responde
     */
    public function charge(PaymentGatewaySetting $settings, int $amountCents, string $token, string $email, string $description, array $metadata = []): ChargeResult;
}
