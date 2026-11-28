<?php

namespace App\Documents;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente de la API de json.pe (https://docs.json.pe): POST /api/dni y /api/ruc con token Bearer; la
 * respuesta trae { success, message, data }. Un 404 es "no existe". Cualquier otro error (token,
 * créditos, límite, caída) es "no disponible": la venta sigue y el cliente se registra a mano.
 * El token nunca se escribe en los logs.
 */
final class JsonPeProvider implements DocumentProvider
{
    public function __construct(private readonly ?string $token, private readonly string $baseUrl) {}

    public function name(): string
    {
        return 'jsonpe';
    }

    public function person(string $dni): ?PersonRecord
    {
        $data = $this->post('dni', ['dni' => $dni]);
        if ($data === null) {
            return null;
        }

        $lastNames = trim(($data['apellido_paterno'] ?? '').' '.($data['apellido_materno'] ?? ''));

        return new PersonRecord($dni, trim((string) ($data['nombres'] ?? '')), $lastNames);
    }

    public function company(string $ruc): ?CompanyRecord
    {
        $data = $this->post('ruc', ['ruc' => $ruc]);
        if ($data === null) {
            return null;
        }

        return new CompanyRecord(
            ruc: $ruc,
            name: trim((string) ($data['nombre_o_razon_social'] ?? '')),
            status: strtoupper(trim((string) ($data['estado'] ?? ''))),
            domicileCondition: strtoupper(trim((string) ($data['condicion'] ?? ''))),
            address: filled($data['direccion_completa'] ?? null) ? $data['direccion_completa'] : ($data['direccion'] ?? null),
            ubigeo: filled($data['ubigeo_sunat'] ?? null) ? $data['ubigeo_sunat'] : null,
        );
    }

    /**
     * @param  array<string, string>  $payload
     * @return array<string, mixed>|null
     */
    private function post(string $endpoint, array $payload): ?array
    {
        if (blank($this->token)) {
            throw new LookupUnavailable('La consulta de DNI/RUC no está configurada.');
        }

        try {
            $response = Http::baseUrl($this->baseUrl)
                ->withToken($this->token)
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(8)
                ->retry(2, 300, fn (\Throwable $e) => $e instanceof ConnectionException, throw: false)
                ->post($endpoint, $payload);
        } catch (ConnectionException) {
            throw new LookupUnavailable('La consulta de DNI/RUC no responde.');
        }

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful() || $response->json('success') !== true || ! is_array($response->json('data'))) {
            $this->report($endpoint, $response);

            throw new LookupUnavailable('La consulta de DNI/RUC no está disponible.');
        }

        return $response->json('data');
    }

    private function report(string $endpoint, Response $response): void
    {
        Log::warning('json.pe no atendió la consulta', [
            'endpoint' => $endpoint,
            'status' => $response->status(),
            'message' => mb_substr((string) $response->json('message'), 0, 120),
        ]);
    }
}
