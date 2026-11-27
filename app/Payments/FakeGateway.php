<?php

namespace App\Payments;

use App\Models\PaymentGatewaySetting;
use Illuminate\Support\Str;

/**
 * Pasarela simulada para probar en local sin cuenta de Culqi (PAYMENTS_DRIVER=fake). Imita los tokens
 * de prueba: cualquier token aprueba salvo los que contienen "declined" (rechazo) o "timeout" (sin
 * respuesta). Nunca se usa en producción.
 */
final class FakeGateway implements PaymentGateway
{
    public function charge(PaymentGatewaySetting $settings, int $amountCents, string $token, string $email, string $description, array $metadata = []): ChargeResult
    {
        if (str_contains($token, 'timeout')) {
            throw new PaymentFailed('La pasarela de pago no responde. Intenta de nuevo en unos minutos o paga con Yape a la tienda.');
        }
        if (str_contains($token, 'declined')) {
            throw new PaymentFailed('Tarjeta rechazada por el banco (simulado).');
        }

        return new ChargeResult('chr_fake_'.Str::lower(Str::random(16)), $amountCents);
    }
}
