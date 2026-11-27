<?php

namespace App\Payments;

use App\Models\PaymentGatewaySetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Culqi API v2 (https://docs.culqi.com): POST /v2/charges con la llave secreta del minimarket. El token
 * (tkn_… o ype_… para Yape) lo genera Culqi Checkout en el navegador con la llave pública. En modo de
 * prueba (sk_test_) Culqi no mueve dinero real.
 */
final class CulqiGateway implements PaymentGateway
{
    public const BASE_URL = 'https://api.culqi.com/v2';

    public function charge(PaymentGatewaySetting $settings, int $amountCents, string $token, string $email, string $description, array $metadata = []): ChargeResult
    {
        try {
            $response = Http::baseUrl((string) config('services.culqi.base_url', self::BASE_URL))
                ->withToken((string) $settings->secret_key)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(20)
                ->post('/charges', [
                    'amount' => $amountCents,
                    'currency_code' => 'PEN',
                    'email' => $email,
                    'source_id' => $token,
                    'description' => mb_substr($description, 0, 80),
                    'metadata' => $metadata,
                ]);
        } catch (ConnectionException) {
            throw new PaymentFailed('La pasarela de pago no responde. Intenta de nuevo en unos minutos o paga con Yape a la tienda.');
        }

        $body = $response->json() ?? [];
        if ($response->successful() && ($body['object'] ?? null) === 'charge' && isset($body['id'])) {
            if ((int) ($body['amount'] ?? 0) !== $amountCents) {
                Log::warning('Culqi devolvió un monto distinto al cobrado', ['charge' => $body['id']]);

                throw new PaymentFailed('El pago no coincide con el total del pedido. No se cobró nada; intenta otra vez.');
            }

            return new ChargeResult((string) $body['id'], $amountCents);
        }

        // Culqi devuelve user_message pensado para el cliente (p. ej. "Tarjeta sin fondos").
        Log::info('Culqi rechazó un cargo', ['status' => $response->status(), 'code' => $body['code'] ?? null]);

        throw new PaymentFailed((string) ($body['user_message'] ?? 'El pago fue rechazado. Prueba con otra tarjeta o paga con Yape a la tienda.'));
    }
}
