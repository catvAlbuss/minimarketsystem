<?php

namespace App\Documents;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente de APIsPERU (https://apisperu.com/servicios/dniruc): GET /api/v1/dni/{dni}?token=… y
 * /api/v1/ruc/{ruc}?token=…. Plan gratis de 1000 consultas al mes. Un 404 o success=false es "no existe";
 * cualquier otro error es "no disponible". El token nunca se escribe en los logs.
 */
final class ApisPeruProvider implements DocumentProvider
{
    public function __construct(private readonly string $token, private readonly string $baseUrl) {}

    public function name(): string
    {
        return 'apisperu';
    }

    public function person(string $dni): ?PersonRecord
    {
        $data = $this->get("dni/{$dni}");
        if ($data === null || blank($data['nombres'] ?? null)) {
            return null;
        }

        return new PersonRecord(
            $dni,
            trim((string) $data['nombres']),
            trim(($data['apellidoPaterno'] ?? '').' '.($data['apellidoMaterno'] ?? '')),
        );
    }

    public function company(string $ruc): ?CompanyRecord
    {
        $data = $this->get("ruc/{$ruc}");
        if ($data === null || blank($data['razonSocial'] ?? null)) {
            return null;
        }

        return new CompanyRecord(
            ruc: $ruc,
            name: trim((string) $data['razonSocial']),
            status: strtoupper(trim((string) ($data['estado'] ?? ''))),
            domicileCondition: strtoupper(trim((string) ($data['condicion'] ?? ''))),
            address: filled($data['direccion'] ?? null) ? $data['direccion'] : null,
            ubigeo: filled($data['ubigeo'] ?? null) ? (string) $data['ubigeo'] : null,
        );
    }

    /** @return array<string, mixed>|null */
    private function get(string $path): ?array
    {
        try {
            $response = Http::baseUrl($this->baseUrl)
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(8)
                ->retry(2, 300, fn (\Throwable $e) => $e instanceof ConnectionException, throw: false)
                ->get($path, ['token' => $this->token]);
        } catch (ConnectionException) {
            throw new LookupUnavailable('La consulta de DNI/RUC no responde.');
        }

        if ($response->status() === 404 || ($response->successful() && $response->json('success') === false)) {
            return null;
        }

        if (! $response->successful() || ! is_array($response->json())) {
            Log::warning('APIsPERU no atendió la consulta', ['path' => strtok($path, '/'), 'status' => $response->status()]);

            throw new LookupUnavailable('La consulta de DNI/RUC no está disponible.');
        }

        return $response->json();
    }
}
