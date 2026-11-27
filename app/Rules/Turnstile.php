<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Verifica el token de Cloudflare Turnstile (CAPTCHA invisible) del checkout público.
 *
 * - Sin TURNSTILE_SECRET_KEY la verificación está desactivada (desarrollo, tests).
 * - Token rechazado por Cloudflare: falla la validación.
 * - Cloudflare no responde: se deja pasar y se registra un aviso. Una caída externa no debe cortar las
 *   ventas online de todas las tiendas; el límite por IP (storefront-checkout) sigue activo.
 */
class Turnstile implements ValidationRule
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public static function enabled(): bool
    {
        return filled(config('services.turnstile.secret_key'));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::enabled()) {
            return;
        }

        if (! is_string($value) || $value === '') {
            $fail('Confirma que no eres un robot para enviar el pedido.');

            return;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(self::VERIFY_URL, [
                'secret' => config('services.turnstile.secret_key'),
                'response' => $value,
                'remoteip' => request()->ip(),
            ]);
        } catch (ConnectionException $exception) {
            Log::warning('Turnstile no respondió; checkout aceptado sin verificación.', ['error' => $exception->getMessage()]);

            return;
        }

        if ($response->failed()) {
            Log::warning('Turnstile respondió con error; checkout aceptado sin verificación.', ['status' => $response->status()]);

            return;
        }

        if ($response->json('success') !== true) {
            $fail('No pudimos verificar que no eres un robot. Vuelve a intentarlo.');
        }
    }
}
